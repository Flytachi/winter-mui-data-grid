<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid;

use Flytachi\Winter\K2\Ppa\Entity\RepositoryViewInterface;
use Flytachi\Winter\K2\Unit\Pagination\Paginator;
use Flytachi\Winter\MuiDataGrid\Schema\GridSchema;

/**
 * Server-side MUI DataGrid adapter (K2).
 *
 * Overlay-only: the caller hands in a repository that already has its
 * `SELECT`, `JOIN`s and base `WHERE` applied. {@see self::wrap()} layers the
 * request's filters (via the schema) on top with `andWhere()`, sets `ORDER BY`
 * from the schema, then delegates pagination + total count to the framework's
 * {@see Paginator::repo()} (single source of truth for the COUNT query).
 *
 * ```php
 * $repo = ProductRepository::instance('p')
 *     ->select('p.id, p.name, c.name category_name')
 *     ->joinLeft(CategoryRepository::instance('c'), 'c.id = p.category_id')
 *     ->where(Qb::eq('p.is_delete', false));
 *
 * $schema = GridSchema::make(
 *     GridColumn::for('name',         'p.name')->filterable(FilterType::String)->sortable(),
 *     GridColumn::for('categoryName', 'c.name')->filterable(FilterType::String)->sortable(),
 * )->defaultOrder('p.name ASC');
 *
 * return ResponseEntity::ok(
 *     MuiGrid::wrap($repo, $request, $schema, fn($r) => ProductResource::from($r))->toArray()
 * );
 * ```
 */
final class MuiGrid
{
    /**
     * Apply MUI filters/sort/pagination to a pre-built repository query.
     *
     * @template TRow
     *
     * @param RepositoryViewInterface       $repo    Pre-built query (SELECT/JOIN/base WHERE applied).
     * @param MuiGridRequest                $request Parsed grid request.
     * @param GridSchema                    $schema  Whitelist of filterable/sortable columns.
     * @param (callable(object): TRow)|null $mapper  Optional per-row transformer (e.g. a Resource).
     *
     * @return MuiGridResponse<TRow>
     * @throws MuiGridException On unknown/non-filterable columns or disallowed operators.
     */
    public static function wrap(
        RepositoryViewInterface $repo,
        MuiGridRequest $request,
        GridSchema $schema,
        ?callable $mapper = null,
    ): MuiGridResponse {
        $where = $schema->buildWhere($request->filterModel);
        if ($where->getQuery() !== '') {
            $repo->andWhere($where);
        }

        $order = $schema->buildOrder($request->sortModel);
        if ($order !== '') {
            $repo->orderBy($order);
        }

        $result = Paginator::repo(
            $repo,
            $request->pageSize,
            $request->offset(),
            mapper: $mapper,
        );

        return new MuiGridResponse(
            rowCount: $result->meta->total,
            rows: $result->data,
        );
    }
}
