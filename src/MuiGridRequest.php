<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid;

use Flytachi\Winter\Kernel\Http\Request\Validation\ListOf;
use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\Min;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\MuiDataGrid\Entity\MGFilterModel;
use Flytachi\Winter\MuiDataGrid\Entity\MGSortItem;

/**
 * Parsed MUI DataGrid request — pagination, sort model and filter model.
 *
 * Hydrated natively by the Winter request layer: `sortModel` via `#[ListOf]`,
 * `filterModel` as a nested DTO (validated via `#[Valid]`). No manual array
 * parsing. Extend this in your module to add domain query params (e.g.
 * `categoryId`, `brandId`) alongside the grid envelope.
 *
 * ```
 * class ProductGridRequest extends MuiGridRequest
 * {
 *     public function __construct(
 *         public ?int $categoryId = null,
 *         int $page = 0,
 *         int $pageSize = 20,
 *         #[ListOf(MGSortItem::class)] array $sortModel = [],
 *         #[Valid] MGFilterModel $filterModel = new MGFilterModel(),
 *     ) {
 *         parent::__construct($page, $pageSize, $sortModel, $filterModel);
 *     }
 * }
 * ```
 */
class MuiGridRequest
{
    /**
     * @param MGSortItem[] $sortModel
     */
    public function __construct(
        #[Min(0)]
        public readonly int $page = 0,
        #[Min(1), Max(10000)]
        public readonly int $pageSize = 20,
        #[ListOf(MGSortItem::class)]
        public readonly array $sortModel = [],
        #[Valid]
        public readonly MGFilterModel $filterModel = new MGFilterModel(),
    ) {
    }

    /** Zero-based row offset derived from page/pageSize. */
    public function offset(): int
    {
        return $this->page * $this->pageSize;
    }
}
