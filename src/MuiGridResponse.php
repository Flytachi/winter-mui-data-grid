<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid;

use JsonSerializable;

/**
 * MUI DataGrid response payload — `{ rowCount, rows }`.
 *
 * Shape matches what the `@mui/x-data-grid` server-side mode expects, so it
 * can be returned to the client as-is.
 *
 * @template TRow
 */
final readonly class MuiGridResponse implements JsonSerializable
{
    /**
     * @param int        $rowCount Total rows matching the filter (ignoring pagination).
     * @param list<TRow> $rows     Current page rows (after the optional mapper).
     */
    public function __construct(
        public int $rowCount,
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

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
