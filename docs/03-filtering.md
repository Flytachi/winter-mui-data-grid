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
| `contains` / `notContains` | `col ILIKE %v%` / `col NOT ILIKE %v%` |
| `startsWith` / `endsWith` | `col ILIKE v%` / `col ILIKE %v` |
| `equals` / `is` / `=` | `col = :v` |
| `not` / `!=` | `col != :v` |
| `>` / `after` | `col > :v` |
| `>=` / `onOrAfter` | `col >= :v` |
| `<` / `before` | `col < :v` |
| `<=` / `onOrBefore` | `col <= :v` |
| `isAnyOf` | `col IN (:v1, :v2, …)` (skipped if the set is empty) |
| `isEmpty` / `isNotEmpty` | `col IS NULL` / `col IS NOT NULL` |

`ILIKE` is PostgreSQL case-insensitive matching. Values are always bound as
parameters — never interpolated.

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

→ `(a.title ILIKE %sql% OR au.name ILIKE %sql%)`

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
        // contains / equals / … → fall back to ILIKE on au.name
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
