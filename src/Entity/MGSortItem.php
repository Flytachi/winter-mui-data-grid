<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

use Flytachi\Winter\Kernel\Http\Request\Validation\In;

/**
 * One MUI DataGrid sort instruction: `{ field, sort }`.
 *
 * Hydrated natively by the Winter request layer (constructor-promoted DTO),
 * so no manual array parsing is needed.
 */
readonly class MGSortItem
{
    public function __construct(
        public string $field = '',
        #[In(['asc', 'ASC', 'desc', 'DESC'])]
        public string $sort = 'asc',
    ) {
    }

    /** True when descending order was requested. */
    public function isDesc(): bool
    {
        return strtolower($this->sort) === 'desc';
    }
}
