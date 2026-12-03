<?php

namespace App\Services\Onboarding;

use App\Enums\Auth\UserRole;
use App\Enums\Http\HttpStatus;
use App\Enums\Onboarding\OwnerInvitationStatus;
use App\Exceptions\BusinessException;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Notifications\Onboarding\OwnerInvitationNotification;
use App\Settings\BusinessSettings;
use App\Traits\Normalizations\NormalizesEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class OwnerInvitationService
{
    use NormalizesEmail;

    private const TOKEN_BYTES = 32;

    public function __construct(protected BusinessSettings $businessSettings) {}

    /**
     * Issue a new single-use owner invitation with the configured validity window, superseding any prior pending invitation for that email.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    public function issue(User $superAdmin, string $email, string $gymName): OwnerInvitation
    {
        if ($superAdmin->role !== UserRole::SUPER_ADMIN) {
            throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
        }

        $normalizedEmail = $this->normalizeEmail($email);
        $trimmedGymName = trim($gymName);

        return DB::transaction(function () use ($superAdmin, $normalizedEmail, $trimmedGymName): OwnerInvitation {
            $this->ensureEmailNotRegistered($normalizedEmail);
            $this->supersedePendingInvitations($normalizedEmail);

            $plainToken = bin2hex(random_bytes(self::TOKEN_BYTES));
            $issuedAt = now()->utc();
            $expiresAt = $issuedAt->toImmutable()->addHours($this->businessSettings->owner_invitation_expiry_hours);

            /** @var OwnerInvitation $invitation */
            $invitation = OwnerInvitation::query()->create([
                'email' => $normalizedEmail,
                'gym_name' => $trimmedGymName,
                'token_hash' => $this->hashPlainToken($plainToken),
                'status' => OwnerInvitationStatus::PENDING,
                'invited_by_user_id' => $superAdmin->id,
                'expires_at' => $expiresAt,
            ]);

            Notification::route('mail', $normalizedEmail)->notify(
                new OwnerInvitationNotification(
                    invitationId: $invitation->id,
                    gymName: $invitation->gym_name,
                    acceptUrl: route('onboarding.invitations.show', ['token' => $plainToken]),
                    expiresAtUtc: $invitation->expires_at->utc(),
                )
            );

            return $invitation;
        });
    }

    /**
     * Reissue a pending or expired invitation, invalidating any earlier link for the same email.
     *
     * @throws BusinessException
     * @throws ValidationException
     */
    public function reissue(User $superAdmin, OwnerInvitation $invitation): OwnerInvitation
    {
        if ($superAdmin->role !== UserRole::SUPER_ADMIN) {
            throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
        }

        if ($invitation->status === OwnerInvitationStatus::ACCEPTED) {
            throw new BusinessException(__('onboarding.invitation_already_accepted'), HttpStatus::CONFLICT);
        }

        return $this->issue($superAdmin, $invitation->email, $invitation->gym_name);
    }

    /**
     * Locate an invitation by its plain secret token.
     */
    public function findByPlainToken(string $plainToken): ?OwnerInvitation
    {
        if ($plainToken === '') {
            return null;
        }

        return OwnerInvitation::query()
            ->where('token_hash', $this->hashPlainToken($plainToken))
            ->first();
    }

    /**
     * Hash a plain secret token using the configured token hashing algorithm.
     */
    public function hashPlainToken(string $plainToken): string
    {
        return hash((string) config('auth.tokens.hash_algo', 'sha256'), $plainToken);
    }

    /**
     * Refuse new-owner invitation issuance if an account with the email already exists.
     *
     * @throws ValidationException
     */
    protected function ensureEmailNotRegistered(string $normalizedEmail): void
    {
        if (User::query()->where('email', $normalizedEmail)->exists()) {
            throw ValidationException::withMessages([
                'email' => [__('onboarding.email_already_registered')],
            ]);
        }
    }

    /**
     * Invalidate any earlier pending invitations for the target email address.
     */
    protected function supersedePendingInvitations(string $normalizedEmail): void
    {
        $now = now()->utc();

        OwnerInvitation::query()
            ->where('email', $normalizedEmail)
            ->where('status', OwnerInvitationStatus::PENDING->value)
            ->update([
                'status' => OwnerInvitationStatus::SUPERSEDED->value,
                'superseded_at' => $now,
                'updated_at' => $now,
            ]);
    }
}
