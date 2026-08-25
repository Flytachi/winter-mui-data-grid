# Filtering

A filter request looks like this:

```json
{
  "filterModel": {
    "logicOperator": "and",
    "items": [
      { "field": "title",  "operator": "contains", "value": "winter" },
      { "field": "views",  "operator": ">=",       "value": 1000 }
    ]
  }
}
```

Each item names a **grid field**, an **operator**, and a **value**. The library
resolves the field through the schema, checks the operator against the column's
`FilterType`, and produces a parameterized `Qb` condition. All items are combined
with the model's `logicOperator` (`and` / `or`).

---

## Operators

The full operator set (`MGOperator`):

| Category | Operators |
|---|---|
| String | `contains`, `notContains`, `startsWith`, `endsWith` |
| Equality | `equals`, `is`, `not`, `=`, `!=` |
| Comparison | `>`, `>=`, `<`, `<=` |
| Date | `after`, `onOrAfter`, `before`, `onOrBefore` |
| Set | `isAnyOf` |
| Null | `isEmpty`, `isNotEmpty` |

These are the operator strings MUI X DataGrid emits; send them verbatim from the
frontend.

### Operator → SQL

| Operator | SQL produced |
|---|---|
| `contains` / `notContains` | `col LIKE %v%` / `col NOT LIKE %v%` \* |
| `startsWith` / `endsWith` | `col LIKE v%` / `col LIKE %v` \* |
| `equals` / `is` / `=` | `col = :v` |
| `not` / `!=` | `col != :v` |
| `>` / `after` | `col > :v` |
| `>=` / `onOrAfter` | `col >= :v` |
| `<` / `before` | `col < :v` |
| `<=` / `onOrBefore` | `col <= :v` |
| `isAnyOf` | `col IN (:v1, :v2, …)` (skipped if the set is empty) |
| `isEmpty` / `isNotEmpty` | `col IS NULL` / `col IS NOT NULL` |

\* The four case-insensitive operators are spelled per the schema's
[`TextMatch`](#database-support) mode — `ILIKE` on PostgreSQL, `LIKE` on
MySQL/SQLite, `lower(col) LIKE` when folded. Values are always bound as
parameters — never interpolated into the SQL string.

### Database support

`ILIKE` is PostgreSQL's case-insensitive `LIKE`. MySQL and SQLite have no such
operator — there it is a **syntax error**, not a slower query. Since MUI's
`contains`, `notContains`, `startsWith` and `endsWith` are case-insensitive by
definition, the right spelling depends on the connection, and the schema resolves
it for you.

| `TextMatch` | SQL for `contains` | For |
|---|---|---|
| `Auto` *(default)* | resolved from the repository's driver | anything |
| `ILike` | `col ILIKE :v` | PostgreSQL |
| `Like` | `col LIKE :v` | MySQL / SQLite — the collation decides the case |
| `Lower` | `lower(col) LIKE lower(:v)` | any engine; also folds non-ASCII |

`Auto` reads the PDO driver off the repository handed to `MuiGrid::wrap()`
(`pgsql` → `ILike`, `mysql`/`sqlite` → `Like`, anything else → `Lower`). The
config is already memoized by the connection pool, so this is a lookup, never a
new connection. Nothing to configure:

```php
$schema = GridSchema::make(
    GridColumn::for('title', 'a.title')->filterable(FilterType::String)->sortable(),
);   // ILIKE on PostgreSQL, LIKE on MySQL/SQLite — same code
```

Pin it when detection can't know better — a binary MySQL collation where `LIKE`
is case-*sensitive*, an exotic driver, or a grid built without a live pool:

```php
GridSchema::make(/* … */)->textMatch(TextMatch::Lower);   // whole schema

GridColumn::for('name', 'au.name')                       // just this column
    ->filterable(FilterType::String)
    ->textMatch(TextMatch::Lower);
```

`Lower` folds both sides — SQL `lower()` on the column, `mb_strtolower()` on the
pattern — so it also fixes non-ASCII matching where `LIKE` is only ASCII-blind
(SQLite's default). It's the portable choice, at the cost of an expression index:
plain `LIKE 'x%'` can use a btree index, `lower(col) LIKE 'x%'` needs one on
`lower(col)`. For `contains` the point is moot — a leading `%` is unindexable on
every engine.

Every other operator — `=`, `!=`, `>`, `>=`, `<`, `<=`, `IN`, `IS NULL`,
`IS NOT NULL` — is standard SQL and renders identically everywhere.

---

## Filter types gate the operators

Every filterable column declares a `FilterType`. Sending an operator outside the
type's set is rejected with `MuiGridException` (HTTP 400). This stops malformed or
malicious input from ever reaching SQL.

| `FilterType` | Allowed operators |
|---|---|
| `String` | contains, notContains, startsWith, endsWith, equals, is, not, =, !=, isAnyOf, isEmpty, isNotEmpty |
| `Number` | equals, is, not, =, !=, >, >=, <, <=, isAnyOf, isEmpty, isNotEmpty |
| `Boolean` | is, equals, =, isEmpty, isNotEmpty |
| `Date` | is, not, equals, =, !=, after, onOrAfter, before, onOrBefore, isEmpty, isNotEmpty |

```php
GridColumn::for('views', 'a.views')->filterable(FilterType::Number);

// { "field": "views", "operator": ">=", "value": 1000 }   → a.views >= :v   ✓
// { "field": "views", "operator": "contains", "value": "1" }
//   → 400  "Operator 'contains' is not allowed for field 'views'"
```

Choose the type by how the value behaves in SQL, not just its PHP type — e.g. a
status column compared only by equality fits `String`; a timestamp fits `Date`.

---

## AND / OR

`filterModel.logicOperator` controls how items combine:

```json
{ "logicOperator": "or",
  "items": [
    { "field": "title",      "operator": "contains", "value": "sql" },
    { "field": "authorName", "operator": "contains", "value": "sql" }
  ] }
```

→ `(a.title LIKE %sql% OR au.name LIKE %sql%)` — or `ILIKE`, per the resolved mode

`and` (the default) joins with `AND`. The value is validated — only
`and`/`or` (any case) is accepted.

An empty `items` array contributes no condition (your base WHERE is untouched).

---

## Per-column overrides

Sometimes a column's filtering needs different SQL than the default mapping —
classically when a **joined display column** should filter on the underlying
**foreign key**. `->filterUsing()` handles exactly this.

The resolver runs **before** the default. Return a `Qb` to take over, or `null` to
fall through to the normal `FilterType` behavior for that operator:

```php
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\MuiDataGrid\Entity\MGFilterItem;
use Flytachi\Winter\MuiDataGrid\Entity\MGOperator;

GridColumn::for('authorName', 'au.name')
    ->filterable(FilterType::String)
    ->sortable()
    ->filterUsing(fn(MGFilterItem $item): ?Qb => match ($item->operator) {
        // "no author" must test the FK id — au.name is NULL via the LEFT JOIN
        MGOperator::IS_EMPTY     => Qb::isNull('a.author_id'),
        MGOperator::IS_NOT_EMPTY => Qb::isNotNull('a.author_id'),
        // contains / equals / … → fall back to the default match on au.name
        default                  => null,
    });
```

Notes:

- The operator is **still gated by the `FilterType` first** — the resolver only
  runs for operators the type already allows. (Declare the column with a type
  whose set includes every operator you handle.)
- Returning `null` for an operator you don't special-case keeps the common
  behavior on autopilot — you only write the exceptions.
- `$item->value` is the raw request value; `$item->operator` is an `MGOperator`
  enum case.

---

## Reading a filter item

If you need the raw model (e.g. in a custom resolver), an `MGFilterItem` exposes:

```php
$item->field;     // string   — grid field name
$item->operator;  // MGOperator (backed enum)
$item->value;     // mixed    — the value sent by the client
```

Next: [Sorting](04-sorting.md).
