<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

readonly class MGFilterModel
{
    /** @var MGFilterItem[] */
    public array $items;
    public string $logicOperator;

    public function __construct(array $data = [])
    {
        $this->logicOperator = strtolower($data['logicOperator'] ?? 'and');

        $items = [];
        foreach ($data['items'] ?? [] as $item) {
            if (is_array($item)) {
                $items[] = MGFilterItem::fromArray($item);
            }
        }
        $this->items = $items;
    }
}
