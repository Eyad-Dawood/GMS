<?php

namespace App\Models;

use App\Enums\Onboarding\OwnerInvitationStatus;
use App\Models\Concerns\HasPagination;
use App\Traits\Normalizations\NormalizesEmail;
use Carbon\CarbonImmutable;
use Database\Factories\OwnerInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $email
 * @property string $gym_name
 * @property string $token_hash
 * @property OwnerInvitationStatus $status
 * @property int $invited_by_user_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $superseded_at
 * @property CarbonImmutable|null $accepted_at
 * @property int|null $accepted_by_user_id
 * @property int|null $gym_id
 * @property int|null $billing_account_id
 */
#[Fillable([
    'email',
    'gym_name',
    'token_hash',
    'status',
    'invited_by_user_id',
    'expires_at',
    'superseded_at',
    'accepted_at',
    'accepted_by_user_id',
    'gym_id',
    'billing_account_id',
])]
#[Hidden(['token_hash'])]
class OwnerInvitation extends Model
{
    /** @use HasFactory<OwnerInvitationFactory> */
    use HasFactory, HasPagination, NormalizesEmail;

    /**
     * Normalize email addresses on assignment.
     *
     * @return Attribute<string, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $this->normalizeEmail($value),
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OwnerInvitationStatus::class,
            'expires_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the SuperAdmin user who issued this invitation.
     */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    /**
     * Get the owner user who accepted this invitation.
     */
    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by_user_id');
    }

    /**
     * Get the gym provisioned when this invitation was accepted.
     */
    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    /**
     * Get the billing account created when this invitation was accepted.
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * Determine whether the 48-hour invitation validity window has elapsed.
     */
    public function isExpired(): bool
    {
        return now()->utc()->greaterThanOrEqualTo($this->expires_at->utc());
    }

    /**
     * Determine whether this invitation is currently pending and unexpired.
     */
    public function isPending(): bool
    {
        return $this->status === OwnerInvitationStatus::PENDING && ! $this->isExpired();
    }

    /**
     * Compute the effective display status (accounting for elapsed expiry on pending rows).
     */
    public function effectiveStatus(): string
    {
        if ($this->status === OwnerInvitationStatus::PENDING && $this->isExpired()) {
            return 'expired';
        }

        return $this->status->value;
    }
}
