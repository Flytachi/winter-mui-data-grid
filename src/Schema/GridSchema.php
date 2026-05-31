<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Schema;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\MuiDataGrid\Entity\MGFilterModel;
use Flytachi\Winter\MuiDataGrid\Entity\MGSortItem;
use Flytachi\Winter\MuiDataGrid\MuiGridException;

/**
 * Whitelist of grid columns plus a fallback ORDER BY.
 *
 * The schema is the single source of truth for what a client may filter and
 * sort by. Anything the request references that is not declared (or not enabled
 * for that operation) is either rejected (filter) or ignored (sort).
 *
 * ```php
 * $schema = GridSchema::make(
 *     GridColumn::for('id',   'p.id')->filterable(FilterType::Number)->sortable(),
 *     GridColumn::for('name', 'p.name')->filterable(FilterType::String)->sortable(),
 * )->defaultOrder('p.is_delete ASC, p.name ASC, p.id ASC');
 * ```
 */
final class GridSchema
{
    /** @var array<string, GridColumn> keyed by MUI field name */
    private array $columns = [];

    private ?string $defaultOrder = null;

    private function __construct(GridColumn ...$columns)
    {
        foreach ($columns as $column) {
            $this->columns[$column->field] = $column;
        }
    }

    public static function make(GridColumn ...$columns): self
    {
        return new self(...$columns);
    }

    /** Fallback ORDER BY clause used when the request carries no (valid) sort. */
    public function defaultOrder(string $order): self
    {
        $this->defaultOrder = $order;
        return $this;
    }

    /**
     * Builds the WHERE condition from the filter model.
     *
     * Unknown or non-filterable fields raise a {@see MuiGridException}; the
     * type gate inside {@see GridColumn::resolveFilter()} rejects disallowed
     * operators. Returns {@see Qb::empty()} when nothing effective remains.
     *
     * @throws MuiGridException
     */
    public function buildWhere(MGFilterModel $model): Qb
    {
        if (empty($model->items)) {
            return Qb::empty();
        }

        $conditions = [];
        foreach ($model->items as $item) {
            $column = $this->columns[$item->field] ?? null;
            if ($column === null) {
                throw new MuiGridException("Column '$item->field' is not allowed for filtering");
            }
            $cond = $column->resolveFilter($item);
            if ($cond !== null) {
                $conditions[] = $cond;
            }
        }

        if (empty($conditions)) {
            return Qb::empty();
        }

        return $model->isOr()
            ? Qb::clip(Qb::or(...$conditions))
            : Qb::and(...$conditions);
    }

    /**
     * Builds the ORDER BY clause from the sort model.
     *
     * Fields that are unknown or not sortable are silently skipped (MUI may
     * send transient sort state). Falls back to {@see defaultOrder()} when no
     * valid sort remains. Returns '' when neither is available.
     *
     * @param MGSortItem[] $sortModel
     */
    public function buildOrder(array $sortModel): string
    {
        $clauses = [];
        foreach ($sortModel as $item) {
            $column = $this->columns[$item->field] ?? null;
            if ($column === null || !$column->isSortable()) {
                continue;
            }
            $clauses[] = $column->orderExpr() . ($item->isDesc() ? ' DESC' : ' ASC');
        }

        if (empty($clauses)) {
            return $this->defaultOrder ?? '';
        }

        return implode(', ', $clauses);
    }
}
