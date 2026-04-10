<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\Kernel\Factory\Entity\RequestException;
use Flytachi\Winter\Kernel\Stereotype\RequestObject;
use Flytachi\Winter\MuiDataGrid\Entity\MGFilterItem;
use Flytachi\Winter\MuiDataGrid\Entity\MGFilterModel;
use Flytachi\Winter\MuiDataGrid\Entity\MGOperator;
use Flytachi\Winter\MuiDataGrid\Entity\MGSortItem;

class MuiGridRequest extends RequestObject
{
    /** @var callable|null */
    private $filterCallback = null;
    private ?string $defaultOrder = null;
    private ?array $allowedColumns = null;
    private array $selectionOverrides = [];

    public MGFilterModel $filterModel;
    /** @var MGSortItem[] */
    public array $sortModel = [];

    /** @var string[]|null Fields visible in the grid. null = all visible. */
    public ?array $visibleColumns = null;

    public function __construct(
        public int $page = 0,
        public int $pageSize = 20,
        ?array $sortModel = null,
        ?array $filterModel = null,
        ?array $visibleColumns = null,
    ) {
        $this->validate('page', ['numeric']);
        $this->validate('pageSize', ['numeric', 'range:1,10000']);

        $this->sortModel = array_map(
            fn(array $item) => MGSortItem::fromArray($item),
            $sortModel ?? []
        );

        $this->filterModel = new MGFilterModel($filterModel ?? []);
        $this->visibleColumns = $visibleColumns;
    }

    /**
     * Returns true if the given field is visible (or no visibility model was sent).
     * Use in overlay mode to conditionally include columns in SELECT.
     *
     * Example:
     * ```php
     * $needsCost = $access->ac_storage_cost && $request->isVisible('cost');
     * ```
     */
    final public function isVisible(string $field): bool
    {
        return $this->visibleColumns === null || in_array($field, $this->visibleColumns, true);
    }

    /**
     * Whitelist of fields allowed for SELECT, sort, and filter.
     * Any field not in this list will be rejected with a RequestException.
     *
     * @param string[] $allowed List of permitted MUI field names.
     */
    final public function allowColumns(array $allowed): void
    {
        $this->allowedColumns = $allowed;
    }

    /**
     * Maps MUI field names to SQL column identifiers for SELECT and ORDER BY.
     * Keys are MUI field names, values are SQL expressions.
     *
     * Example:
     * ```php
     * $request->overrideSelection([
     *     'createdAt' => 'created_at',
     *     'userName'  => 'u.name',
     * ]);
     * ```
     *
     * @param array<string, string> $resetNames
     */
    final public function overrideSelection(array $resetNames = []): void
    {
        $this->selectionOverrides = $resetNames;
    }

    /**
     * Sets a custom filter callback to replace the default LIKE/eq logic.
     * The callback receives an MGFilterItem and must return a Qb condition or null to skip.
     *
     * Example:
     * ```php
     * $request->overrideFilter(function(MGFilterItem $item): ?Qb {
     *     return match($item->operator) {
     *         MGOperator::CONTAINS => Qb::like('p.name', "%{$item->value}%", true),
     *         default              => null,
     *     };
     * });
     * ```
     *
     * @param callable|null $callback function(MGFilterItem $item): ?Qb
     */
    final public function overrideFilter(?callable $callback): void
    {
        $this->filterCallback = $callback;
    }

    /**
     * Sets a fallback ORDER BY clause used when sortModel is empty.
     *
     * Example:
     * ```php
     * $request->overrideOrder('created_at DESC, name ASC');
     * ```
     */
    final public function overrideOrder(?string $defaultContext = null): void
    {
        $this->defaultOrder = $defaultContext;
    }

    /**
     * Builds a SQL SELECT clause from allowedColumns and overrideSelection.
     * If visibleColumns is set, only intersecting columns are selected.
     * Returns '*' when allowColumns() was not called.
     *
     * @internal Called by MuiGridWrapper.
     */
    final public function selection(): string
    {
        if ($this->allowedColumns === null) {
            return '*';
        }

        $cols = $this->allowedColumns;

        if ($this->visibleColumns !== null) {
            $cols = array_intersect($cols, $this->visibleColumns);
        }

        if (empty($cols)) {
            return '*';
        }

        $parts = array_map(function (string $col): string {
            $sql = $this->selectionOverrides[$col] ?? $col;
            return ($sql !== $col) ? "$sql AS $col" : $col;
        }, $cols);

        return implode(', ', $parts);
    }

    /**
     * Builds a WHERE Qb condition from filterModel items.
     * Validates each field against allowedColumns when set.
     *
     * @internal Called by MuiGridWrapper.
     */
    final public function filter(): Qb
    {
        if (empty($this->filterModel->items)) {
            return Qb::empty();
        }

        $callback = $this->filterCallback
            ?? fn(MGFilterItem $item): ?Qb => $this->defaultFilterCallback($item);

        $conditions = [];
        foreach ($this->filterModel->items as $item) {
            if ($this->allowedColumns !== null && !in_array($item->field, $this->allowedColumns, true)) {
                throw new RequestException("Column '$item->field' is not allowed for filtering");
            }
            $cond = $callback($item);
            if ($cond !== null) {
                $conditions[] = $cond;
            }
        }

        if (empty($conditions)) {
            return Qb::empty();
        }

        return $this->filterModel->logicOperator === 'or'
            ? Qb::clip(Qb::or(...$conditions))
            : Qb::and(...$conditions);
    }

    /**
     * Builds a SQL ORDER BY string from sortModel.
     * Falls back to overrideOrder() when sortModel is empty.
     *
     * @internal Called by MuiGridWrapper.
     */
    final public function order(): string
    {
        $clauses = [];

        foreach ($this->sortModel as $item) {
            if ($this->allowedColumns !== null && !in_array($item->field, $this->allowedColumns, true)) {
                continue;
            }
            $field = $this->selectionOverrides[$item->field] ?? $item->field;
            self::assertSafeFieldName($field);
            $dir = strtolower($item->sort) === 'desc' ? 'DESC' : 'ASC';
            $clauses[] = "$field $dir";
        }

        if (empty($clauses) && $this->defaultOrder !== null) {
            return $this->defaultOrder;
        }

        return implode(', ', $clauses);
    }

    private function defaultFilterCallback(MGFilterItem $item): ?Qb
    {
        $field = $this->selectionOverrides[$item->field] ?? $item->field;
        self::assertSafeFieldName($field);
        $value = $item->value;

        return match ($item->operator) {
            // String
            MGOperator::CONTAINS     => Qb::like($field, "%$value%", true),
            MGOperator::NOT_CONTAINS => Qb::notLike($field, "%$value%", true),
            MGOperator::STARTS_WITH  => Qb::like($field, "$value%", true),
            MGOperator::ENDS_WITH    => Qb::like($field, "%$value", true),
            // Equality
            MGOperator::EQUALS, MGOperator::IS, MGOperator::EQ => Qb::eq($field, $value),
            MGOperator::NOT, MGOperator::NEQ                   => Qb::neq($field, $value),
            // Numeric / comparison
            MGOperator::GT, MGOperator::AFTER        => Qb::gt($field, $value),
            MGOperator::GTE, MGOperator::ON_OR_AFTER => Qb::gte($field, $value),
            MGOperator::LT, MGOperator::BEFORE       => Qb::lt($field, $value),
            MGOperator::LTE, MGOperator::ON_OR_BEFORE => Qb::lte($field, $value),
            // Set
            MGOperator::IS_ANY_OF => Qb::in($field, (array) $value),
            // Null checks
            MGOperator::IS_EMPTY     => Qb::isNull($field),
            MGOperator::IS_NOT_EMPTY => Qb::isNotNull($field),
            default                  => null,
        };
    }

    /**
     * Validates that a field name contains only safe SQL identifier characters.
     * Prevents SQL injection via column names (which cannot be parameterized by PDO).
     *
     * Allowed pattern: letters, digits, underscore, dot (e.g. 'name', 'p.name', 'created_at').
     *
     * @throws RequestException if the field name contains unsafe characters.
     */
    private static function assertSafeFieldName(string $field): void
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_.]*$/', $field)) {
            throw new RequestException("Invalid field name: '$field'");
        }
    }
}
