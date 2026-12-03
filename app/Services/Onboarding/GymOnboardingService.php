<?php

namespace App\Services\Onboarding;

use App\DTOs\Onboarding\AcceptOwnerInvitationData;
use App\DTOs\Onboarding\OwnerInvitationInspectionResult;
use App\DTOs\Onboarding\OwnerOnboardingResult;
use App\Enums\Auth\UserRole;
use App\Enums\Http\HttpStatus;
use App\Enums\Onboarding\OwnerInvitationStatus;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Settings\BusinessSettings;
use App\Traits\Normalizations\NormalizesEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GymOnboardingService
{
    use NormalizesEmail;

    private const DEFAULT_GYM_SLUG = 'gym';

    private const MAX_SLUG_LENGTH = 255;

    private const MAX_SLUG_ATTEMPTS = 5;

    private const SLUG_SUFFIX_LENGTH = 6;

    private const GYM_SLUG_UNIQUE_INDEX = 'gyms_slug_unique';

    private const USER_EMAIL_UNIQUE_INDEX = 'users_email_unique';

    public function __construct(
        protected OwnerInvitationService $invitationService,
        protected BusinessSettings $businessSettings,
    ) {}

    /**
     * Inspect an invitation token for display without disclosing accepted outcomes to unauthenticated or foreign visitors.
     *
     * @throws BusinessException
     */
    public function inspectForDisplay(string $plainToken, ?User $actingUser): OwnerInvitationInspectionResult
    {
        $invitation = $this->invitationService->findByPlainToken($plainToken);

        if (! $invitation) {
            throw new BusinessException(__('onboarding.invitation_unavailable'), HttpStatus::NOT_FOUND);
        }

        if ($invitation->status === OwnerInvitationStatus::ACCEPTED) {
            if ($this->isAcceptingOwnerReplay($invitation, $actingUser)) {
                $gym = $invitation->gym()->with('billingAccount')->firstOrFail();

                return new OwnerInvitationInspectionResult(
                    invitation: $invitation,
                    replayed: true,
                    gym: $gym,
                );
            }

            throw new BusinessException(__('onboarding.invitation_unavailable'), HttpStatus::GONE);
        }

        $this->guardInvitationAcceptability($invitation);

        return new OwnerInvitationInspectionResult(
            invitation: $invitation,
        );
    }

    /**
     * Atomically accept a valid single-use owner invitation and provision the gym, owner, billing account, and configured trial.
     *
     * @throws BusinessException
     */
    public function accept(string $plainToken, AcceptOwnerInvitationData $data, ?User $actingUser = null): OwnerOnboardingResult
    {
        $tokenHash = $this->invitationService->hashPlainToken($plainToken);

        return DB::transaction(function () use ($tokenHash, $data, $actingUser): OwnerOnboardingResult {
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

            $this->guardInvitationAcceptability($invitation, lockEmailForUpdate: true);

            $acceptedAt = now()->utc();
            $claimed = $this->claimPendingInvitation($invitation, $acceptedAt);

            if ($claimed !== 1) {
                throw new BusinessException(__('onboarding.invitation_unavailable'), HttpStatus::CONFLICT);
            }

            return $this->provisionGymTenant($invitation, $data, $acceptedAt);
        });
    }

    /**
     * Resolve the existing gym ID when an authenticated owner replays an already-accepted invitation.
     */
    public function findAcceptingOwnerReplayGymId(string $plainToken, ?User $actingUser): ?int
    {
        $existingInvitation = $this->invitationService->findByPlainToken($plainToken);

        if (
            $existingInvitation === null
            || ! $this->isAcceptingOwnerReplay($existingInvitation, $actingUser)
        ) {
            return null;
        }

        return (int) $existingInvitation->gym_id;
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
     * @throws BusinessException
     */
    protected function handleAcceptedInvitation(OwnerInvitation $invitation, ?User $actingUser): OwnerOnboardingResult
    {
        if (! $this->isAcceptingOwnerReplay($invitation, $actingUser)) {
            throw new BusinessException(__('onboarding.invitation_unavailable'), HttpStatus::GONE);
        }

        /** @var Gym $gym */
        $gym = $invitation->gym()->with('billingAccount')->firstOrFail();
        /** @var User $owner */
        $owner = $invitation->acceptedBy()->firstOrFail();

        return new OwnerOnboardingResult(
            gym: $gym,
            owner: $owner,
            invitation: $invitation,
            replayed: true,
        );
    }

    /**
     * Ensure a non-accepted invitation is still valid and its email is unallocated.
     *
     * @throws BusinessException
     */
    protected function guardInvitationAcceptability(OwnerInvitation $invitation, bool $lockEmailForUpdate = false): void
    {
        if ($invitation->status === OwnerInvitationStatus::SUPERSEDED) {
            throw new BusinessException(__('onboarding.invitation_superseded'), HttpStatus::GONE);
        }

        if ($invitation->isExpired()) {
            throw new BusinessException(__('onboarding.invitation_expired'), HttpStatus::GONE);
        }

        if ($this->emailAlreadyRegistered($invitation->email, $lockEmailForUpdate)) {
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
     * Provision the billing account, gym tenant, owner user, and configured trial window.
     */
    protected function provisionGymTenant(
        OwnerInvitation $invitation,
        AcceptOwnerInvitationData $data,
        Carbon $acceptedAt,
    ): OwnerOnboardingResult {
        $trialStartsAt = $acceptedAt->toImmutable()->utc();
        $trialEndsAt = $trialStartsAt->addHours($this->businessSettings->gym_trial_duration_hours);
        $gymName = trim($data->gymName);

        /** @var BillingAccount $billingAccount */
        $billingAccount = BillingAccount::query()->create([
            'name' => $gymName,
            'subscription_tier' => $data->tier,
            'trial_starts_at' => $trialStartsAt,
            'trial_ends_at' => $trialEndsAt,
        ]);

        $gym = $this->createGymWithUniqueSlug($billingAccount, $gymName, $data->timezone);
        $owner = $this->createOwnerUser($invitation, $data, $gym);
        $owner->markEmailAsVerified();

        $invitation->update([
            'accepted_by_user_id' => $owner->id,
            'gym_id' => $gym->id,
            'billing_account_id' => $billingAccount->id,
        ]);

        $gym->setRelation('billingAccount', $billingAccount);

        return new OwnerOnboardingResult(
            gym: $gym,
            owner: $owner,
            invitation: $invitation->refresh(),
            replayed: false,
        );
    }

    /**
     * Determine whether an account already owns this email address.
     */
    protected function emailAlreadyRegistered(string $email, bool $lockForUpdate = false): bool
    {
        return User::query()
            ->where('email', $this->normalizeEmail($email))
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->exists();
    }

    /**
     * Persist a gym with a globally unique slug using savepoint-backed bounded retries on slug collisions.
     *
     * @throws BusinessException
     * @throws UniqueConstraintViolationException
     */
    protected function createGymWithUniqueSlug(BillingAccount $billingAccount, string $gymName, string $timezone): Gym
    {
        $baseSlug = $this->buildBaseSlug($gymName);
        $lastException = null;

        for ($attempt = 1; $attempt <= self::MAX_SLUG_ATTEMPTS; $attempt++) {
            $slug = $this->buildSlugCandidate($baseSlug, $attempt);

            try {
                /** @var Gym */
                return DB::transaction(fn (): Gym => Gym::query()->create([
                    'billing_account_id' => $billingAccount->id,
                    'name' => $gymName,
                    'slug' => $slug,
                    'timezone' => $timezone,
                ]));
            } catch (UniqueConstraintViolationException $exception) {
                if (! $this->isUniqueConstraintOn($exception, self::GYM_SLUG_UNIQUE_INDEX, 'slug')) {
                    throw $exception;
                }

                $lastException = $exception;
            }
        }

        throw new BusinessException(
            __('onboarding.gym_slug_conflict'),
            HttpStatus::CONFLICT,
            previous: $lastException,
        );
    }

    /**
     * Persist the new owner user, attributing email unique constraint violations accurately.
     *
     * @throws BusinessException
     * @throws UniqueConstraintViolationException
     */
    protected function createOwnerUser(OwnerInvitation $invitation, AcceptOwnerInvitationData $data, Gym $gym): User
    {
        try {
            /** @var User */
            return User::query()->create([
                'name' => trim($data->ownerName),
                'email' => $this->normalizeEmail($invitation->email),
                'password' => $data->password,
                'role' => UserRole::OWNER,
                'gym_id' => $gym->id,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if ($this->isUniqueConstraintOn($exception, self::USER_EMAIL_UNIQUE_INDEX, 'email')) {
                throw new BusinessException(
                    __('onboarding.email_already_registered'),
                    HttpStatus::CONFLICT,
                    previous: $exception,
                );
            }

            throw $exception;
        }
    }

    /**
     * Build a normalized, column-bounded base slug from the gym name.
     */
    protected function buildBaseSlug(string $gymName): string
    {
        $slug = rtrim(substr(Str::slug($gymName), 0, self::MAX_SLUG_LENGTH), '-');

        return $slug === '' ? self::DEFAULT_GYM_SLUG : $slug;
    }

    /**
     * Build the slug candidate for the current attempt, respecting the 255-character column limit.
     */
    protected function buildSlugCandidate(string $baseSlug, int $attempt): string
    {
        if ($attempt === 1) {
            return $baseSlug;
        }

        $maxBaseLength = self::MAX_SLUG_LENGTH - self::SLUG_SUFFIX_LENGTH - 1;
        $truncatedBase = rtrim(substr($baseSlug, 0, $maxBaseLength), '-');

        if ($truncatedBase === '') {
            $truncatedBase = self::DEFAULT_GYM_SLUG;
        }

        return "{$truncatedBase}-{$this->generateSlugSuffix()}";
    }

    /**
     * Generate a 6-character random lowercase alphanumeric collision suffix.
     */
    protected function generateSlugSuffix(): string
    {
        return Str::lower(Str::random(self::SLUG_SUFFIX_LENGTH));
    }

    /**
     * Determine whether a unique constraint violation belongs to the expected index or column.
     */
    protected function isUniqueConstraintOn(
        UniqueConstraintViolationException $exception,
        string $indexName,
        string $columnName,
    ): bool {
        return $exception->index === $indexName || in_array($columnName, $exception->columns, true);
    }
}
