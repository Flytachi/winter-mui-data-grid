<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Schema;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\MuiDataGrid\Entity\MGFilterItem;
use Flytachi\Winter\MuiDataGrid\MuiGridException;

/**
 * Declarative definition of one grid field.
 *
 * A column maps a MUI field name (what the frontend sends) to a trusted SQL
 * expression, and declares whether it may be filtered (with a {@see FilterType}
 * gate) and/or sorted (optionally by a custom SQL expression).
 *
 * Fluent builder:
 * ```
 * GridColumn::for('name', 'p.name')
 *     ->filterable(FilterType::String)
 *     ->sortable();
 *
 * // custom sort expression (e.g. natural-ish ordering):
 * GridColumn::for('title', 'p.title')
 *     ->filterable(FilterType::String)
 *     ->sortable("regexp_replace(p.title, '\\d+$', '')");
 *
 * // per-column filter override (return null to fall back to the type default):
 * GridColumn::for('brandName', 'b.name')
 *     ->filterable(FilterType::String)
 *     ->filterUsing(fn(MGFilterItem $i) => match ($i->operator) {
 *         MGOperator::IS_EMPTY     => Qb::isNull('p.brand_id'),
 *         MGOperator::IS_NOT_EMPTY => Qb::isNotNull('p.brand_id'),
 *         default                  => null,
 *     });
 * ```
 *
 * Only filterable and/or sortable columns belong in a schema — the schema is
 * the whitelist of what a client is allowed to filter/sort by.
 */
final class GridColumn
{
    private ?FilterType $filterType = null;

    private bool $sortable = false;
    /** Custom SQL ORDER BY expression; null = order by {@see $sql}. */
    private ?string $sortExpr = null;

    /** Per-column dialect override; null = inherit the schema's mode. */
    private ?TextMatch $textMatch = null;

    /** @var (callable(MGFilterItem): ?Qb)|null */
    private $filterResolver = null;

    private function __construct(
        public readonly string $field,
        public readonly string $sql,
    ) {
    }

    /**
     * @param string $field MUI field name sent by the frontend.
     * @param string $sql   Trusted SQL column/expression it maps to (e.g. `p.name`).
     */
    public static function for(string $field, string $sql): self
    {
        return new self($field, $sql);
    }

    /** Allow filtering on this column, gated by the given value type. */
    public function filterable(FilterType $type): self
    {
        $this->filterType = $type;
        return $this;
    }

    /**
     * Allow sorting on this column.
     *
     * @param string|null $sqlExpr Optional custom ORDER BY expression (trusted,
     *                             NOT validated — it comes from your code, not
     *                             the request). Defaults to the column's `$sql`.
     */
    public function sortable(?string $sqlExpr = null): self
    {
        $this->sortable = true;
        $this->sortExpr = $sqlExpr;
        return $this;
    }

    /**
     * Override the default operator→Qb mapping for this column.
     *
     * The resolver receives the {@see MGFilterItem} and returns a {@see Qb}, or
     * null to fall back to the {@see FilterType} default for the operator.
     *
     * A second argument carries the resolved {@see TextMatch} mode, so a resolver
     * that wants the standard behavior for some operators can forward it to
     * {@see MGOperator::toQb()}. Declare it only if you need it — a one-parameter
     * closure is fine.
     *
     * @param callable(MGFilterItem, TextMatch): ?Qb $resolver
     */
    public function filterUsing(callable $resolver): self
    {
        $this->filterResolver = $resolver;
        return $this;
    }

    /**
     * Pin how this column's case-insensitive string operators render.
     *
     * Overrides the schema's mode for this column only — useful when one column
     * needs `lower()` folding (a non-ASCII name on SQLite, a binary collation on
     * MySQL) while the rest of the grid is fine with the connection's default.
     * {@see TextMatch::Auto} means "inherit", the same as not calling this.
     */
    public function textMatch(TextMatch $mode): self
    {
        $this->textMatch = $mode;
        return $this;
    }

    public function isFilterable(): bool
    {
        return $this->filterType !== null;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /** SQL expression to ORDER BY for this column (custom expr or base sql). */
    public function orderExpr(): string
    {
        return $this->sortExpr ?? $this->sql;
    }

    /**
     * Builds the Qb condition for a filter item targeting this column.
     *
     * - Validates the operator against the column's {@see FilterType}.
     * - Tries the per-column resolver first (if set); null falls through to the
     *   operator's default {@see MGOperator::toQb()} mapping.
     *
     * @param MGFilterItem $item Filter instruction from the request.
     * @param TextMatch $textMatch Schema-level mode, used unless this column pins its own.
     * @throws MuiGridException When the operator is not allowed for the type.
     */
    public function resolveFilter(MGFilterItem $item, TextMatch $textMatch): ?Qb
    {
        if ($this->filterType === null) {
            throw new MuiGridException("Column '$this->field' is not filterable");
        }
        if (!$this->filterType->supports($item->operator)) {
            throw new MuiGridException(
                "Operator '{$item->operator->value}' is not allowed for field '$this->field'"
            );
        }

        $mode = $this->textMatch === null || $this->textMatch === TextMatch::Auto
            ? $textMatch
            : $this->textMatch;

        if ($this->filterResolver !== null) {
            $custom = ($this->filterResolver)($item, $mode);
            if ($custom !== null) {
                return $custom;
            }
        }

        return $item->operator->toQb($this->sql, $item->value, $mode);
    }
}
