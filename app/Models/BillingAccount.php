<?php

namespace App\Models;

use App\Enums\Billing\SubscriptionTier;
use App\Models\Concerns\HasPagination;
use Carbon\CarbonImmutable;
use Database\Factories\BillingAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property SubscriptionTier $subscription_tier
 * @property CarbonImmutable $trial_starts_at
 * @property CarbonImmutable $trial_ends_at
 */
#[Fillable(['name', 'subscription_tier', 'trial_starts_at', 'trial_ends_at'])]
class BillingAccount extends Model
{
    /** @use HasFactory<BillingAccountFactory> */
    use HasFactory, HasPagination;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subscription_tier' => SubscriptionTier::class,
            'trial_starts_at' => 'immutable_datetime',
            'trial_ends_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get all gym tenants billed under this billing account.
     */
    public function gyms(): HasMany
    {
        return $this->hasMany(Gym::class);
    }

    /**
     * Get all owner invitations linked to this billing account.
     */
    public function ownerInvitations(): HasMany
    {
        return $this->hasMany(OwnerInvitation::class);
    }
}
