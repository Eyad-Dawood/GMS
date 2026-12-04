<?php

namespace App\Traits\Normalizations;

trait NormalizesExternalReference
{
    /**
     * Normalize an external payment or correction reference by trimming whitespace and uppercasing.
     */
    protected function normalizeExternalReference(?string $reference): ?string
    {
        if ($reference === null) {
            return null;
        }

        $trimmed = trim($reference);

        if ($trimmed === '') {
            return null;
        }

        return mb_strtoupper($trimmed);
    }
}
