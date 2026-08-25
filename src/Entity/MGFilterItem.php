<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

/**
 * One MUI DataGrid filter instruction: `{ field, operator, value }`.
 *
 * Hydrated natively by the Winter request layer — `operator` is a backed enum
 * cast directly from the incoming string (an unknown operator value is rejected
 * with a RequestException).
 */
readonly class MGFilterItem
{
    public function __construct(
        public string $field = '',
        public MGOperator $operator = MGOperator::CONTAINS,
        public mixed $value = null,
    ) {
    }
}
