<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Entity;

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
}
