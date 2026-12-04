<?php

namespace App\Models;

use App\Enums\Auth\UserRole;
use App\Enums\Billing\SubscriptionTier;
use App\Models\Concerns\HasPagination;
use App\Services\Billing\SubscriptionLifecycleService;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Database\Factories\GymFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $billing_account_id
 * @property string $name
 * @property string $slug
 * @property string $timezone
 */
#[Fillable(['billing_account_id', 'name', 'slug', 'timezone'])]
class Gym extends Model
{
    /** @use HasFactory<GymFactory> */
    use HasFactory, HasPagination;

    /**
     * Scope gyms matching a search term across gym metadata and owner identity.
     *
     * @param  Builder<Gym>  $query
     * @return Builder<Gym>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $search = trim((string) $term);

        if ($search === '') {
            return $query;
        }

        $like = '%'.$search.'%';

        return $query->where(function (Builder $nested) use ($like): void {
            $nested->where('name', 'like', $like)
                ->orWhere('slug', 'like', $like)
                ->orWhereHas('owner', function (Builder $ownerQuery) use ($like): void {
                    $ownerQuery->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
        });
    }

    /**
     * Get the billing account associated with this gym tenant.
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * Get all users scoped to this gym tenant.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the primary owner account for this gym tenant.
     */
    public function owner(): HasOne
    {
        return $this->hasOne(User::class)->where('role', UserRole::OWNER->value);
    }

    /**
     * Get all owner invitations linked to this gym tenant.
     */
    public function ownerInvitations(): HasMany
    {
        return $this->hasMany(OwnerInvitation::class);
    }

    /**
     * Get the effective subscription tier for this gym from its billing account lifecycle.
     */
    public function subscriptionTier(): SubscriptionTier
    {
        return app(SubscriptionLifecycleService::class)
            ->snapshot($this->billingAccount)
            ->effectiveTier;
    }

    /**
     * Convert a UTC instant into this gym's local timezone for display.
     */
    public function formatLocalDeadline(?CarbonImmutable $utc): ?CarbonImmutable
    {
        return $utc?->utc()->setTimezone($this->timezone);
    }

    /**
     * Get the configured entitlement limits for this gym's tier.
     *
     * @return array{max_active_members: int|null, max_trainers: int|null, max_locations: int|null}
     */
    public function entitlements(?BusinessSettings $businessSettings = null): array
    {
        return ($businessSettings ?? app(BusinessSettings::class))
            ->entitlementsFor($this->subscriptionTier());
    }

    /**
     * Get the exact UTC trial start instant.
     */
    public function trialStartsAtUtc(): CarbonImmutable
    {
        return $this->billingAccount->trial_starts_at->utc();
    }

    /**
     * Get the exact UTC trial end instant.
     */
    public function trialEndsAtUtc(): CarbonImmutable
    {
        return $this->billingAccount->trial_ends_at->utc();
    }

    /**
     * Get the total trial duration in hours.
     */
    public function trialDurationHours(): int
    {
        return (int) $this->trialStartsAtUtc()->diffInHours($this->trialEndsAtUtc());
    }

    /**
     * Get the trial start instant converted to this gym's local timezone.
     */
    public function trialStartsAtLocal(): CarbonImmutable
    {
        return $this->trialStartsAtUtc()->setTimezone($this->timezone);
    }

    /**
     * Get the trial end instant converted to this gym's local timezone.
     */
    public function trialEndsAtLocal(): CarbonImmutable
    {
        return $this->trialEndsAtUtc()->setTimezone($this->timezone);
    }
}
