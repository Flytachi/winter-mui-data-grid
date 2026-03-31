<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid;

class MuiGridResponse
{
    public function __construct(
        public readonly int $rowCount,
        public array $rows,
    ) {
    }

    public function toArray(): array
    {
        return [
            'rowCount' => $this->rowCount,
            'rows'     => $this->rows,
        ];
    }
}
