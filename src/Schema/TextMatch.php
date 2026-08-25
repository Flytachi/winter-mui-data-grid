<?php

declare(strict_types=1);

namespace Flytachi\Winter\MuiDataGrid\Schema;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\Ppa\Entity\RepositoryInterface;
use Flytachi\Winter\Ppa\Pool\PpaConnectionPool;
use LogicException;
use Throwable;

/**
 * How the case-insensitive string operators render into SQL.
 *
 * `contains`, `notContains`, `startsWith` and `endsWith` are case-insensitive in
 * MUI DataGrid, and SQL has no portable spelling for that:
 *
 * - PostgreSQL has `ILIKE`.
 * - MySQL has no `ILIKE` at all — it is a syntax error. Plain `LIKE` is already
 *   case-insensitive under the usual `*_ci` collations.
 * - SQLite has no `ILIKE` either; `LIKE` is case-insensitive for ASCII.
 *
 * The right spelling is therefore a property of the connection, not of the grid.
 * {@see self::Auto} — the default — reads it from the repository's database
 * config; the other cases pin it explicitly.
 *
 * ```
 * GridSchema::make(…)->textMatch(TextMatch::Like);          // whole schema
 * GridColumn::for('title', 'a.title')
 *     ->filterable(FilterType::String)
 *     ->textMatch(TextMatch::Lower);                        // one column
 * ```
 */
enum TextMatch
{
    /** Detect from the repository's database driver. The default. */
    case Auto;

    /** `col ILIKE :v` — PostgreSQL. */
    case ILike;

    /** `col LIKE :v` — MySQL / SQLite, where the collation decides the case. */
    case Like;

    /** `lower(col) LIKE lower(:v)` — standard SQL, valid on any engine. */
    case Lower;

    /**
     * Concrete mode for a PDO driver name.
     *
     * An unrecognised driver falls back to {@see self::Lower} — slower than a
     * native case-insensitive match, but valid SQL everywhere.
     *
     * @param string $driver PDO driver name, e.g. `pgsql`, `mysql`, `sqlite`.
     */
    public static function forDriver(string $driver): self
    {
        return match (strtolower($driver)) {
            'pgsql' => self::ILike,
            'mysql', 'sqlite' => self::Like,
            default => self::Lower,
        };
    }

    /**
     * Concrete mode for the database a repository talks to.
     *
     * Reads the driver off the repository's config through
     * {@see PpaConnectionPool::getConfigDb()}, which memoizes it — this costs a
     * lookup, never a new connection. Falls back to {@see self::Lower} when the
     * config cannot be resolved (no pool, unregistered config, test doubles).
     *
     * @param RepositoryInterface $repository Repository whose connection decides the dialect.
     */
    public static function forRepository(RepositoryInterface $repository): self
    {
        try {
            $config = PpaConnectionPool::getConfigDb($repository->getDbConfigClassName());
            return self::forDriver($config->getDriver());
        } catch (Throwable) {
            return self::Lower;
        }
    }

    /**
     * Renders a case-insensitive pattern match in this mode.
     *
     * {@see self::Lower} folds the pattern with `mb_strtolower()` on the PHP side
     * and the column with SQL `lower()`. The two can disagree on exotic locales;
     * pin {@see self::ILike} or {@see self::Like} if that matters to you.
     *
     * @param string $column Trusted SQL column or expression.
     * @param string $pattern LIKE pattern, wildcards included.
     * @param bool $negated Render the negated form (`NOT LIKE` / `NOT ILIKE`).
     * @throws LogicException When called on {@see self::Auto}, which must be resolved first.
     */
    public function match(string $column, string $pattern, bool $negated = false): Qb
    {
        return match ($this) {
            self::ILike => $negated
                ? Qb::notLike($column, $pattern, true)
                : Qb::like($column, $pattern, true),
            self::Like => $negated
                ? Qb::notLike($column, $pattern)
                : Qb::like($column, $pattern),
            self::Lower => $negated
                ? Qb::notLike("lower($column)", mb_strtolower($pattern))
                : Qb::like("lower($column)", mb_strtolower($pattern)),
            self::Auto => throw new LogicException(
                'TextMatch::Auto must be resolved to a concrete mode before rendering SQL.'
            ),
        };
    }
}
