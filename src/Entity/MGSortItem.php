<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

readonly class MGSortItem
{
    public function __construct(
        public string $field = '',
        public string $sort = 'asc',
    ) {
    }

    public static function fromArray(array $input): self
    {
        return new self(
            field: $input['field'] ?? '',
            sort: strtolower($input['sort'] ?? 'asc'),
        );
    }
}
