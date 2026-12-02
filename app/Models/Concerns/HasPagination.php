<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Configures per-model pagination defaults from config/pagination.php.
 *
 * @mixin Model
 */
trait HasPagination
{
    /**
     * Initialize the model's resolved default page size.
     */
    public function initializeHasPagination(): void
    {
        /** @var array<class-string<Model>, int> $overrides */
        $overrides = config('pagination.models', []);
        $perPage = $overrides[static::class] ?? config('pagination.default', 15);

        if (is_numeric($perPage) && (int) $perPage > 0) {
            $this->setPerPage((int) $perPage);
        }
    }
}
