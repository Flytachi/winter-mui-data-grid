# Upgrading

## 3.0 — from 2.x

Winter 4 renamed the framework's root namespace (`…\Winter\K2\…` → `…\Winter\Kernel\…`)
and moved the data layer out of the kernel into its own package,
[`flytachi/winter-ppa`](https://packagist.org/packages/flytachi/winter-ppa). This
release follows those two moves.

The same release also fixes the one thing that was never portable: the
case-insensitive string operators used to be hard-coded to PostgreSQL's `ILIKE`.
See [step 3](#3-two-signatures-changed) and [step 4](#4-contains-is-no-longer-postgresql-only).

Request and response payloads are byte-identical, and a grid endpoint written for
2.x needs no rewrite — just new `use` lines.

---

### 1. Bump the constraint

```bash
composer require flytachi/winter-mui-data-grid:^3.0
```

Composer pulls `flytachi/winter-kernel` `^4.0` and `flytachi/winter-ppa` `^1.0`
along with it. If your own `composer.json` pins the kernel at `^3.0`, bump that
too — otherwise the resolver refuses the install.

### 2. Rewrite the imports

Only framework types moved. Everything under `Flytachi\Winter\MuiDataGrid\…` and
`Flytachi\Winter\Cdo\Qb` is untouched.

| 2.x | 3.0 | Now lives in |
|---|---|---|
| `…\K2\Http\Request\Validation\{ListOf, Valid, In, Min, Max, Positive, …}` | `Flytachi\Winter\Kernel\Http\Request\Validation\…` | winter-kernel |
| `…\K2\Http\Request\Annotation\RequestJson` | `Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson` | winter-kernel |
| `…\K2\Http\Request\RequestException` | `Flytachi\Winter\Kernel\Http\Request\RequestException` | winter-kernel |
| `…\K2\Http\Response\ResponseEntity` | `Flytachi\Winter\Kernel\Http\Response\ResponseEntity` | winter-kernel |
| `…\K2\Route\Annotation\{RequestMapping, PostMapping, …}` | `Flytachi\Winter\Kernel\Route\Annotation\…` | winter-kernel |
| `…\K2\Ppa\Entity\RepositoryViewInterface` | `Flytachi\Winter\Ppa\Entity\RepositoryViewInterface` | **winter-ppa** |
| `…\K2\Unit\Pagination\Paginator` | `Flytachi\Winter\Ppa\Pagination\Paginator` | **winter-ppa** |

The last two rows are the ones that bite: they are *not* a `K2` → `Kernel`
rename, they left the kernel entirely. Rewrite them **before** the blanket rename:

```bash
grep -rl 'Winter\\K2' src | xargs perl -pi -e '
  s{Flytachi\\Winter\\K2\\Ppa\\Entity}{Flytachi\\Winter\\Ppa\\Entity}g;
  s{Flytachi\\Winter\\K2\\Unit\\Pagination}{Flytachi\\Winter\\Ppa\\Pagination}g;
  s{Flytachi\\Winter\\K2}{Flytachi\\Winter\\Kernel}g;
'
```

### 3. Two signatures changed

Only reachable if you call the low-level pieces yourself; the fluent API
(`GridColumn::for()`, `GridSchema::make()`, `MuiGrid::wrap()`) is untouched.

| 2.x | 3.0 |
|---|---|
| `MGOperator::toQb($column, $value)` | `MGOperator::toQb($column, $value, TextMatch $mode)` |
| `GridColumn::resolveFilter($item)` | `GridColumn::resolveFilter($item, TextMatch $mode)` |
| `GridSchema::buildWhere($model)` | `GridSchema::buildWhere($model, ?TextMatch $mode = null)` |

**`filterUsing()` resolvers keep working as written.** The resolved mode is passed
as a second argument, and PHP ignores arguments a closure doesn't declare — so
`fn(MGFilterItem $i) => …` is still valid. Declare the second parameter only when
you want to reuse the standard matching:

```php
->filterUsing(fn(MGFilterItem $i, TextMatch $m): ?Qb => /* … */)
```

### 4. `contains` is no longer PostgreSQL-only

2.x emitted `ILIKE` for `contains`, `notContains`, `startsWith` and `endsWith`
unconditionally. That is a **syntax error** on MySQL and SQLite, so those four
operators could not work there at all.

3.0 resolves the spelling from the repository's driver
([`TextMatch::Auto`](03-filtering.md#database-support), the default): `ILIKE` on
PostgreSQL, `LIKE` on MySQL/SQLite, `lower(col) LIKE lower(:v)` on anything else.

- **PostgreSQL projects:** nothing changes, the emitted SQL is identical.
- **MySQL / SQLite projects:** grids that were impossible now work. If you carried
  a `filterUsing()` workaround that re-spelled `LIKE` by hand, you can delete it —
  keeping it is harmless, an explicit resolver still wins.
- **Anything else** (Oracle, a custom `DbConfig`): you get the portable `Lower`
  form. Pin `->textMatch(...)` if you want a different one.

---

### Compatibility

| winter-mui-data-grid | winter-kernel | winter-ppa | PHP |
|---|---|---|---|
| `3.x` | `^4.0` | `^1.0` | `>= 8.4` |
| `2.x` | `^3.0` | *(shipped inside the kernel)* | `>= 8.4` |

There is no build of this library that spans both — the namespaces are mutually
exclusive. Upgrade the framework and the adapter in the same step.

---

See also: [Getting started](01-getting-started.md) · [Schema](02-schema.md) ·
[Filtering](03-filtering.md) · [Sorting](04-sorting.md) ·
[Requests & responses](05-requests-and-responses.md) · [Recipes](06-recipes.md).
