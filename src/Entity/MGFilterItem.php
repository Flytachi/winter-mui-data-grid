<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

readonly class MGFilterItem
{
    public ?MGOperator $operator;

    public function __construct(
        public string $field = '',
        string $operator = 'contains',
        public mixed $value = null,
    ) {
        $this->operator = MGOperator::tryFrom($operator);
    }

    public static function fromArray(array $input): self
    {
        return new self(
            field: $input['field'] ?? '',
            operator: $input['operator'] ?? 'contains',
            value: $input['value'] ?? null,
        );
    }
}
