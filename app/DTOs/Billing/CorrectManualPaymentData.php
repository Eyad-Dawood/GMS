<?php

namespace App\DTOs\Billing;

final readonly class CorrectManualPaymentData
{
    public function __construct(
        public string $correctionReference,
        public string $reason,
    ) {}

    /**
     * Construct a payment correction DTO from validated request data.
     *
     * @param  array{
     *     correction_reference: string,
     *     reason: string
     * }  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            correctionReference: mb_strtoupper(trim($data['correction_reference'])),
            reason: trim($data['reason']),
        );
    }
}
