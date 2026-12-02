<?php

namespace App\Services\Onboarding;

use App\Enums\Auth\UserRole;
use App\Enums\Billing\SubscriptionTier;
use App\Enums\Http\HttpStatus;
use App\Enums\Onboarding\OwnerInvitationStatus;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Traits\Normalizations\NormalizesEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GymOnboardingService
{
    use NormalizesEmail;

    public function __construct(protected OwnerInvitationService $invitationService) {}

    /**
     * Inspect an invitation token for display without disclosing accepted outcomes to unauthenticated or foreign visitors.
     *
     * @return array{
     *     outcome: 'pending'|'replay'|'invalid',
     *     invitation?: OwnerInvitation,
     *     gym?: Gym,
     *     http_status?: HttpStatus,
     *     message?: string
     * }
     */
    public function inspectForDisplay(string $plainToken, ?User $actingUser): array
    {
        $invitation = $this->invitationService->findByPlainToken($plainToken);

        if (! $invitation) {
            return [
                'outcome' => 'invalid',
                'http_status' => HttpStatus::NOT_FOUND,
                'message' => __('onboarding.invitation_unavailable'),
            ];
        }

        if ($invitation->status === OwnerInvitationStatus::ACCEPTED) {
            if ($this->isAcceptingOwnerReplay($invitation, $actingUser)) {
                $gym = $invitation->gym()->with('billingAccount')->firstOrFail();

                return [
                    'outcome' => 'replay',
                    'invitation' => $invitation,
                    'gym' => $gym,
                ];
            }

            return [
                'outcome' => 'invalid',
                'http_status' => HttpStatus::GONE,
                'message' => __('onboarding.invitation_unavailable'),
            ];
        }

        if ($invitation->status === OwnerInvitationStatus::SUPERSEDED) {
            return [
                'outcome' => 'invalid',
                'http_status' => HttpStatus::GONE,
                'message' => __('onboarding.invitation_superseded'),
            ];
        }

        if ($invitation->isExpired()) {
            return [
                'outcome' => 'invalid',
                'http_status' => HttpStatus::GONE,
                'message' => __('onboarding.invitation_expired'),
            ];
        }

        if ($this->emailAlreadyRegistered($invitation->email)) {
            return [
                'outcome' => 'invalid',
                'http_status' => HttpStatus::CONFLICT,
                'message' => __('onboarding.email_already_registered'),
            ];
        }

        return [
            'outcome' => 'pending',
            'invitation' => $invitation,
        ];
    }

    /**
     * Atomically accept a valid single-use owner invitation and provision the gym, owner, billing account, and 336-hour trial.
     *
     * @param  array{gym_name: string, owner_name: string, password: string, tier: string, timezone: string}  $data
     * @return array{gym: Gym, owner: User, invitation: OwnerInvitation, replayed: bool}
     *
     * @throws BusinessException
     */
    public function accept(string $plainToken, array $data, ?User $actingUser = null): array
    {
        $tokenHash = hash('sha256', $plainToken);

        try {
            return DB::transaction(function () use ($tokenHash, $data, $actingUser): array {
                /** @var OwnerInvitation|null $invitation */
                $invitation = OwnerInvitation::query()
                    ->where('token_hash', $tokenHash)
                    ->lockForUpdate()
                    ->first();

                if (! $invitation) {
                    throw new BusinessException(__('onboarding.invitation_unavailable'), HttpStatus::NOT_FOUND);
                }

                if ($invitation->status === OwnerInvitationStatus::ACCEPTED) {
                    return $this->handleAcceptedInvitation($invitation, $actingUser);
                }

                $this->guardInvitationAcceptability($invitation);

                $acceptedAt = now()->utc();
                $claimed = $this->claimPendingInvitation($invitation, $acceptedAt);

                if ($claimed !== 1) {
                    throw new BusinessException(__('onboarding.invitation_unavailable'), HttpStatus::CONFLICT);
                }

                return $this->provisionGymTenant($invitation, $data, $acceptedAt);
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException(__('onboarding.email_already_registered'), HttpStatus::CONFLICT);
        }
    }

    /**
     * Determine whether the authenticated visitor is the owner who originally accepted this invitation.
     */
    public function isAcceptingOwnerReplay(OwnerInvitation $invitation, ?User $actingUser): bool
    {
        return $actingUser !== null
            && $invitation->accepted_by_user_id !== null
            && (int) $actingUser->id === (int) $invitation->accepted_by_user_id
            && $invitation->gym_id !== null;
    }

    /**
     * Handle an invitation that has already been accepted.
     *
     * @return array{gym: Gym, owner: User, invitation: OwnerInvitation, replayed: bool}
     *
     * @throws BusinessException
     */
    protected function handleAcceptedInvitation(OwnerInvitation $invitation, ?User $actingUser): array
    {
        if (! $this->isAcceptingOwnerReplay($invitation, $actingUser)) {
            throw new BusinessException(__('onboarding.invitation_unavailable'), HttpStatus::GONE);
        }

        /** @var Gym $gym */
        $gym = $invitation->gym()->with('billingAccount')->firstOrFail();
        /** @var User $owner */
        $owner = $invitation->acceptedBy()->firstOrFail();

        return [
            'gym' => $gym,
            'owner' => $owner,
            'invitation' => $invitation,
            'replayed' => true,
        ];
    }

    /**
     * Ensure a locked non-accepted invitation is still valid and its email is unallocated.
     *
     * @throws BusinessException
     */
    protected function guardInvitationAcceptability(OwnerInvitation $invitation): void
    {
        if ($invitation->status === OwnerInvitationStatus::SUPERSEDED) {
            throw new BusinessException(__('onboarding.invitation_superseded'), HttpStatus::GONE);
        }

        if ($invitation->isExpired()) {
            throw new BusinessException(__('onboarding.invitation_expired'), HttpStatus::GONE);
        }

        $normalizedEmail = $this->normalizeEmail($invitation->email);

        if (User::query()->where('email', $normalizedEmail)->lockForUpdate()->exists()) {
            throw new BusinessException(__('onboarding.email_already_registered'), HttpStatus::CONFLICT);
        }
    }

    /**
     * Perform an atomic conditional claim so concurrent acceptances allow at most one winner.
     */
    protected function claimPendingInvitation(OwnerInvitation $invitation, Carbon $acceptedAt): int
    {
        return OwnerInvitation::query()
            ->whereKey($invitation->id)
            ->where('status', OwnerInvitationStatus::PENDING->value)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', $acceptedAt)
            ->update([
                'status' => OwnerInvitationStatus::ACCEPTED->value,
                'accepted_at' => $acceptedAt,
                'updated_at' => $acceptedAt,
            ]);
    }

    /**
     * Provision the billing account, gym tenant, owner user, and exact 336-hour trial.
     *
     * @param  array{gym_name: string, owner_name: string, password: string, tier: string, timezone: string}  $data
     * @return array{gym: Gym, owner: User, invitation: OwnerInvitation, replayed: bool}
     */
    protected function provisionGymTenant(
        OwnerInvitation $invitation,
        array $data,
        Carbon $acceptedAt,
    ): array {
        $trialStartsAt = $acceptedAt->toImmutable()->utc();
        $trialEndsAt = $trialStartsAt->addHours(336);
        $tier = SubscriptionTier::from($data['tier']);
        $gymName = trim($data['gym_name']);

        /** @var BillingAccount $billingAccount */
        $billingAccount = BillingAccount::query()->create([
            'name' => $gymName,
            'subscription_tier' => $tier,
            'trial_starts_at' => $trialStartsAt,
            'trial_ends_at' => $trialEndsAt,
        ]);

        /** @var Gym $gym */
        $gym = Gym::query()->create([
            'billing_account_id' => $billingAccount->id,
            'name' => $gymName,
            'slug' => $this->generateUniqueSlug($gymName),
            'timezone' => $data['timezone'],
        ]);

        /** @var User $owner */
        $owner = User::query()->create([
            'name' => trim($data['owner_name']),
            'email' => $this->normalizeEmail($invitation->email),
            'password' => $data['password'],
            'role' => UserRole::OWNER,
            'gym_id' => $gym->id,
        ]);
        $owner->forceFill(['email_verified_at' => $acceptedAt])->save();

        $invitation->update([
            'accepted_by_user_id' => $owner->id,
            'gym_id' => $gym->id,
            'billing_account_id' => $billingAccount->id,
        ]);

        $gym->setRelation('billingAccount', $billingAccount);

        return [
            'gym' => $gym,
            'owner' => $owner,
            'invitation' => $invitation->refresh(),
            'replayed' => false,
        ];
    }

    /**
     * Determine whether an account already owns this email address.
     */
    protected function emailAlreadyRegistered(string $email): bool
    {
        return User::query()
            ->where('email', $this->normalizeEmail($email))
            ->exists();
    }

    /**
     * Generate a unique URL-safe slug for the new gym tenant.
     */
    protected function generateUniqueSlug(string $gymName): string
    {
        $base = Str::slug($gymName);
        if ($base === '') {
            $base = 'gym';
        }

        $slug = $base;
        $suffix = 2;

        while (Gym::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
