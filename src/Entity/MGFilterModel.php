<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

use Flytachi\Winter\Kernel\Http\Request\Validation\In;
use Flytachi\Winter\Kernel\Http\Request\Validation\ListOf;

/**
 * MUI DataGrid filter model: `{ logicOperator, items: [...] }`.
 *
 * `items` is hydrated as a list of {@see MGFilterItem} via Winter's `#[ListOf]`
 * (each element validated inline). `logicOperator` is `and` (default) or `or`.
 */
readonly class MGFilterModel
{
    /** @param MGFilterItem[] $items */
    public function __construct(
        #[ListOf(MGFilterItem::class)]
        public array $items = [],
        #[In(['and', 'AND', 'or', 'OR'])]
        public string $logicOperator = 'and',
    ) {
    }

    /** True when items should be combined with OR (default is AND). */
    public function isOr(): bool
    {
        return strtolower($this->logicOperator) === 'or';
    }
}
