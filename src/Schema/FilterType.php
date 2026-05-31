<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Schema;

use Flytachi\Winter\MuiDataGrid\Entity\MGOperator;

/**
 * Filter value type of a grid column. Gates which {@see MGOperator}s a column
 * accepts — sending an operator outside the type's allowed set is rejected with
 * a RequestException by the schema, protecting the SQL from malformed frontend
 * input.
 */
enum FilterType
{
    case String;
    case Number;
    case Boolean;
    case Date;

    /**
     * Operators permitted for this type.
     *
     * @return MGOperator[]
     */
    public function operators(): array
    {
        return match ($this) {
            self::String => [
                MGOperator::CONTAINS, MGOperator::NOT_CONTAINS,
                MGOperator::STARTS_WITH, MGOperator::ENDS_WITH,
                MGOperator::EQUALS, MGOperator::IS, MGOperator::NOT,
                MGOperator::EQ, MGOperator::NEQ,
                MGOperator::IS_ANY_OF,
                MGOperator::IS_EMPTY, MGOperator::IS_NOT_EMPTY,
            ],
            self::Number => [
                MGOperator::EQUALS, MGOperator::IS, MGOperator::NOT,
                MGOperator::EQ, MGOperator::NEQ,
                MGOperator::GT, MGOperator::GTE, MGOperator::LT, MGOperator::LTE,
                MGOperator::IS_ANY_OF,
                MGOperator::IS_EMPTY, MGOperator::IS_NOT_EMPTY,
            ],
            self::Boolean => [
                MGOperator::IS, MGOperator::EQUALS, MGOperator::EQ,
                MGOperator::IS_EMPTY, MGOperator::IS_NOT_EMPTY,
            ],
            self::Date => [
                MGOperator::IS, MGOperator::NOT,
                MGOperator::EQUALS, MGOperator::EQ, MGOperator::NEQ,
                MGOperator::AFTER, MGOperator::ON_OR_AFTER,
                MGOperator::BEFORE, MGOperator::ON_OR_BEFORE,
                MGOperator::IS_EMPTY, MGOperator::IS_NOT_EMPTY,
            ],
        };
    }

    /** Whether the given operator is allowed for this filter type. */
    public function supports(MGOperator $operator): bool
    {
        return in_array($operator, $this->operators(), true);
    }
}
