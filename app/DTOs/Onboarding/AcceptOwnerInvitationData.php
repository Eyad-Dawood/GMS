<?php

namespace App\DTOs\Onboarding;

use App\Enums\Billing\SubscriptionTier;
use SensitiveParameter;

final readonly class AcceptOwnerInvitationData
{
    public function __construct(
        public string $gymName,
        public string $ownerName,
        #[SensitiveParameter]
        public string $password,
        public SubscriptionTier $tier,
        public string $timezone,
    ) {}

    /**
     * Construct an input DTO from validated onboarding acceptance data.
     *
     * @param  array{
     *     gym_name: string,
     *     owner_name: string,
     *     password: string,
     *     tier: SubscriptionTier|string,
     *     timezone: string
     * }  $data
     */
    public static function fromArray(#[SensitiveParameter] array $data): self
    {
        return new self(
            gymName: $data['gym_name'],
            ownerName: $data['owner_name'],
            password: $data['password'],
            tier: $data['tier'] instanceof SubscriptionTier
                ? $data['tier']
                : SubscriptionTier::from($data['tier']),
            timezone: $data['timezone'],
        );
    }

    /**
     * Redact sensitive credential fields from debug output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'gymName' => $this->gymName,
            'ownerName' => $this->ownerName,
            'password' => '[REDACTED]',
            'tier' => $this->tier,
            'timezone' => $this->timezone,
        ];
    }
}
