<?php

namespace App\Services\Onboarding;

use App\Enums\Auth\UserRole;
use App\Enums\Http\HttpStatus;
use App\Enums\Onboarding\OwnerInvitationStatus;
use App\Exceptions\BusinessException;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Notifications\Onboarding\OwnerInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class OwnerInvitationService
{
    /**
     * Issue a new single-use 48-hour owner invitation, superseding any prior pending invitation for that email.
     *
     * @throws BusinessException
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

            $plainToken = bin2hex(random_bytes(32));
            $issuedAt = now()->utc();
            $expiresAt = $issuedAt->toImmutable()->addHours(48);

            /** @var OwnerInvitation $invitation */
            $invitation = OwnerInvitation::query()->create([
                'email' => $normalizedEmail,
                'gym_name' => $trimmedGymName,
                'token_hash' => hash('sha256', $plainToken),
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
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();
    }

    /**
     * Normalize an email address for conflict checks and persistence.
     */
    protected function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Refuse new-owner invitation issuance if an account with the email already exists.
     *
     * @throws BusinessException
     */
    protected function ensureEmailNotRegistered(string $normalizedEmail): void
    {
        if (User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()) {
            throw new BusinessException(__('onboarding.email_already_registered'), HttpStatus::UNPROCESSABLE_ENTITY);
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
