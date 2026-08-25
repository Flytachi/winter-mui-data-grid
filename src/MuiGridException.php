<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid;

use Flytachi\Winter\Kernel\Http\Request\RequestException;

/**
 * Thrown for invalid MUI DataGrid input — unknown/non-filterable column,
 * disallowed operator, or a bad column reference surfacing from the DB.
 *
 * Extends Winter's {@see RequestException} so the router responds 400 with the
 * message (request-layer validation messages are exempt from the cause-only
 * rule).
 */
class MuiGridException extends RequestException
{
}
