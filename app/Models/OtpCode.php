<?php

namespace App\Models;

use App\Enums\Auth\OtpPurpose;
use App\Models\Concerns\HasPagination;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'purpose', 'code', 'expires_at', 'used_at'])]
#[Hidden(['code'])]
class OtpCode extends Model
{
    use HasPagination;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => OtpPurpose::class,
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * Get the user that owns the OTP code.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether the OTP code has expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
