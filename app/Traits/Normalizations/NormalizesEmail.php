<?php

namespace App\Traits\Normalizations;

trait NormalizesEmail
{
    /**
     * Normalize an email address by trimming surrounding whitespace and converting to lowercase.
     */
    protected function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        return mb_strtolower(trim($email));
    }
}
