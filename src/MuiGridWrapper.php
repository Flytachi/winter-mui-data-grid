<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid;

use Flytachi\Winter\Cdo\Connection\CDOStatement;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\Edo\Entity\RepositoryInterface;

class MuiGridWrapper
{
    /**
     * Builds a paginated MUI DataGrid-compatible response from a repository and request.
     *
     * Two modes controlled by the `$overlay` flag:
     *
     * **Auto mode** (`overlay = false`):
     * The wrapper builds SELECT, WHERE, and ORDER BY from scratch using the request.
     * Throws MuiGridException if the repository already has SELECT, WHERE, or ORDER BY defined.
     *
     * **Overlay mode** (`overlay = true`):
     * The repository is pre-built by the caller (custom JOINs, conditional SELECT,
     * business-level WHERE). The wrapper appends MUI filters via andWhere(),
     * overrides ORDER BY, and applies LIMIT/OFFSET on top.
     * Use this when SQL cannot be fully expressed through the request alone.
     *
     * Example (auto mode):
     * ```php
     * $request->allowColumns(['id', 'name', 'quantity']);
     * $request->overrideOrder('name ASC');
     * $response = MuiGridWrapper::paginate($repo, $request, Qb::eq('warehouse_id', $id));
     * return new Resp($response->toArray());
     * ```
     *
     * Example (overlay mode):
     * ```php
     * $repo->select('i.id, p.name product_name, i.quantity')
     *      ->joinLeft(...)->where(Qb::eq('i.warehouse_id', $id));
     * $request->overrideFilter(fn(MGFilterItem $item) => match($item->operator) { ... });
     * $response = MuiGridWrapper::paginate($repo, $request, overlay: true);
     * ```
     *
     * @param RepositoryInterface $repo             Repository instance to query.
     * @param MuiGridRequest      $request          Parsed MUI DataGrid request.
     * @param Qb|null             $headQueryBuilder Base WHERE condition (auto mode only).
     * @param bool                $overlay          true = overlay mode, false = auto mode.
     *
     * @return MuiGridResponse
     * @throws MuiGridException
     */
    final public static function paginate(
        RepositoryInterface $repo,
        MuiGridRequest $request,
        ?Qb $headQueryBuilder = null,
        bool $overlay = false,
    ): MuiGridResponse {
        if (!$overlay) {
            if ($repo->getSql('option') !== null) {
                throw new MuiGridException(
                    'Repository already has a SELECT clause. Use overlay: true for pre-built queries.'
                );
            }
            if ($repo->getSql('where') !== null) {
                throw new MuiGridException(
                    'Repository already has a WHERE clause. Use overlay: true for pre-built queries.'
                );
            }
            if ($repo->getSql('order') !== null) {
                throw new MuiGridException(
                    'Repository already has an ORDER BY clause. Use overlay: true for pre-built queries.'
                );
            }
        }

        try {
            $offset = $request->page * $request->pageSize;
            $muiFilter = $request->filter();

            if (!$overlay) {
                $repo->select($request->selection());
                $repo->where(Qb::and(
                    $headQueryBuilder ?: Qb::empty(),
                    $muiFilter
                ));
            } else {
                if ($muiFilter->getQuery() !== '') {
                    $repo->andWhere($muiFilter);
                }
            }

            $repo->orderBy($request->order());

            $rowCount = self::countRecords($repo);

            $repo->limit($request->pageSize, $offset);

            return new MuiGridResponse(
                rowCount: $rowCount,
                rows: $repo->findAll() ?: [],
            );
        } catch (\Throwable $e) {
            // PostgreSQL: column does not exist (42703)
            if ((int) $e->getCode() === 42703) {
                $message = $e->getMessage();
                if (preg_match('/column "(.*?)" does not exist/i', $message, $matches)) {
                    throw new MuiGridException(
                        "Invalid column reference: `$matches[1]` does not exist",
                        previous: $e
                    );
                }
                throw new MuiGridException(
                    'Invalid column name in request. Check your field mappings.',
                    previous: $e
                );
            }
            throw $e;
        }
    }

    private static function countRecords(RepositoryInterface $repo): int
    {
        $sql = self::prepareCountSql($repo->buildSql());
        $stmt = new CDOStatement($repo->db()->prepare($sql));

        if ($repo->getSql('binds')) {
            $method = method_exists($stmt, 'bindTypedValue') ? 'bindTypedValue' : 'bindValue';
            foreach ($repo->getSql('binds') as $hash => $value) {
                foreach ($repo->getSql('binds') as $bind) {
                    $stmt->{$method}($bind->getName(), $bind->getValue());
                }
            }
        }

        $stmt->getStmt()->execute();
        return (int) $stmt->getStmt()->fetchColumn();
    }

    private static function prepareCountSql(string $sql): string
    {
        $sql = preg_replace('/\s+LIMIT\s+\d+/i', '', $sql);
        $sql = preg_replace('/\s+OFFSET\s+\d+/i', '', $sql);
        $sql = preg_replace('/\s+FOR\s+UPDATE/i', '', $sql);
        return 'SELECT COUNT(*) FROM (' . $sql . ') AS tmp';
    }
}
