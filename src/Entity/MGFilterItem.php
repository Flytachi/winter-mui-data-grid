<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

/**
 * One MUI DataGrid filter instruction: `{ field, operator, value }`.
 *
 * Hydrated natively by the K2 request layer — `operator` is a backed enum
 * cast directly from the incoming string (K2 throws a RequestException on an
 * unknown operator value).
 */
readonly class MGFilterItem
{
    public function __construct(
        public string $field = '',
        public MGOperator $operator = MGOperator::CONTAINS,
        public array|string|int|float|null $value = null,
    ) {
    }
}
