<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

use Flytachi\Winter\Cdo\Qb;

/**
 * MUI DataGrid filter operators.
 *
 * Each case knows how to render itself into a {@see Qb} condition via
 * {@see self::toQb()} — the mapping is universal; which operators a given
 * column accepts is gated separately by {@see \Flytachi\Winter\MuiDataGrid\Schema\FilterType}.
 */
enum MGOperator: string
{
    // String
    case CONTAINS     = 'contains';
    case NOT_CONTAINS = 'notContains';
    case STARTS_WITH  = 'startsWith';
    case ENDS_WITH    = 'endsWith';

    // Equality
    case EQUALS = 'equals';
    case IS     = 'is';
    case NOT    = 'not';
    case EQ     = '=';
    case NEQ    = '!=';

    // Numeric / comparison
    case GT  = '>';
    case GTE = '>=';
    case LT  = '<';
    case LTE = '<=';

    // Date
    case AFTER        = 'after';
    case ON_OR_AFTER  = 'onOrAfter';
    case BEFORE       = 'before';
    case ON_OR_BEFORE = 'onOrBefore';

    // Set
    case IS_ANY_OF = 'isAnyOf';

    // Null checks
    case IS_EMPTY     = 'isEmpty';
    case IS_NOT_EMPTY = 'isNotEmpty';

    /**
     * Renders this operator against a (trusted) SQL column expression and value.
     *
     * Returns null when the value/operator combination produces no condition
     * (e.g. IS_ANY_OF with an empty set) so the caller can skip it.
     *
     * @param string $column Trusted SQL column/expression (resolved from the schema).
     * @param mixed  $value  Raw filter value from the request.
     */
    public function toQb(string $column, mixed $value): ?Qb
    {
        return match ($this) {
            // String
            self::CONTAINS     => Qb::like($column, "%$value%", true),
            self::NOT_CONTAINS => Qb::notLike($column, "%$value%", true),
            self::STARTS_WITH  => Qb::like($column, "$value%", true),
            self::ENDS_WITH    => Qb::like($column, "%$value", true),
            // Equality
            self::EQUALS, self::IS, self::EQ => Qb::eq($column, $value),
            self::NOT, self::NEQ            => Qb::neq($column, $value),
            // Numeric / comparison / date
            self::GT, self::AFTER         => Qb::gt($column, $value),
            self::GTE, self::ON_OR_AFTER  => Qb::gte($column, $value),
            self::LT, self::BEFORE        => Qb::lt($column, $value),
            self::LTE, self::ON_OR_BEFORE => Qb::lte($column, $value),
            // Set
            self::IS_ANY_OF => empty((array) $value) ? null : Qb::in($column, (array) $value),
            // Null checks
            self::IS_EMPTY     => Qb::isNull($column),
            self::IS_NOT_EMPTY => Qb::isNotNull($column),
        };
    }
}
