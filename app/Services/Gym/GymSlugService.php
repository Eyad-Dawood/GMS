<?php

namespace App\Services\Gym;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GymSlugService
{
    private const DEFAULT_SLUG = 'gym';

    private const MAX_LENGTH = 255;

    private const MAX_ATTEMPTS = 5;

    private const SUFFIX_LENGTH = 6;

    private const UNIQUE_INDEX = 'gyms_slug_unique';

    /**
     * Persist a gym with a globally unique slug using nested savepoints and bounded retries on slug collisions.
     *
     * The callback must perform only gym persistence with no external or non-repeatable side effects,
     * as it may be invoked up to MAX_ATTEMPTS times across savepoint retries.
     *
     * @param  callable(string): Gym  $createGym
     *
     * @throws BusinessException
     * @throws UniqueConstraintViolationException
     */
    public function createWithUniqueSlug(string $gymName, callable $createGym): Gym
    {
        $baseSlug = $this->buildBaseSlug($gymName);
        $lastException = null;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $slug = $this->buildSlugCandidate($baseSlug, $attempt);

            try {
                /** @var Gym */
                return DB::transaction(fn (): Gym => $createGym($slug));
            } catch (UniqueConstraintViolationException $exception) {
                if (! $this->isGymSlugUniqueViolation($exception)) {
                    throw $exception;
                }

                $lastException = $exception;
            }
        }

        throw new BusinessException(
            __('gym.slug_conflict'),
            HttpStatus::CONFLICT,
            previous: $lastException,
        );
    }

    /**
     * Build a normalized, column-bounded base slug from the gym name.
     */
    protected function buildBaseSlug(string $gymName): string
    {
        $slug = rtrim(substr(Str::slug($gymName), 0, self::MAX_LENGTH), '-');

        return $slug === '' ? self::DEFAULT_SLUG : $slug;
    }

    /**
     * Build the slug candidate for the given attempt, keeping the total length within 255 characters.
     */
    protected function buildSlugCandidate(string $baseSlug, int $attempt): string
    {
        if ($attempt === 1) {
            return $baseSlug;
        }

        $maxBaseLength = self::MAX_LENGTH - self::SUFFIX_LENGTH - 1;
        $truncatedBase = rtrim(substr($baseSlug, 0, $maxBaseLength), '-');

        if ($truncatedBase === '') {
            $truncatedBase = self::DEFAULT_SLUG;
        }

        return "{$truncatedBase}-{$this->generateSlugSuffix()}";
    }

    /**
     * Generate a 6-character random lowercase alphanumeric collision suffix.
     */
    protected function generateSlugSuffix(): string
    {
        return Str::lower(Str::random(self::SUFFIX_LENGTH));
    }

    /**
     * Determine whether a unique constraint violation specifically targets gyms.slug across supported drivers.
     */
    protected function isGymSlugUniqueViolation(UniqueConstraintViolationException $exception): bool
    {
        return $exception->index === self::UNIQUE_INDEX
            || (
                $exception->index === null
                && $exception->columns === ['slug']
                && str_contains($exception->getMessage(), 'gyms.slug')
            );
    }
}
