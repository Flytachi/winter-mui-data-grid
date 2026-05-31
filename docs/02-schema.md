# Schema & columns

The schema is the heart of the library. It declares the grid's columns and acts
as the **whitelist** that protects your query from arbitrary client input.

```php
use Flytachi\Winter\MuiDataGrid\Schema\FilterType;
use Flytachi\Winter\MuiDataGrid\Schema\GridColumn;
use Flytachi\Winter\MuiDataGrid\Schema\GridSchema;

$schema = GridSchema::make(
    GridColumn::for('title', 'a.title')->filterable(FilterType::String)->sortable(),
    GridColumn::for('views', 'a.views')->filterable(FilterType::Number)->sortable(),
)->defaultOrder('a.created_at DESC');
```

---

## `GridColumn`

A column maps one **grid field name** (what the frontend sends) to one **trusted
SQL expression**, and declares what may be done with it.

### `GridColumn::for(string $field, string $sql): GridColumn`

- `$field` — the grid field name. Must match the DataGrid column's `field` prop.
- `$sql` — the SQL column or expression it maps to. This is **trusted**: it comes
  from your code, not the request. It can be a plain column (`a.title`), a
  qualified join column (`au.name`), or any expression (`coalesce(a.nick, a.name)`).

A freshly created column is **neither filterable nor sortable** — you opt in
explicitly. Declaring a column you never enable for filtering or sorting has no
purpose; only add columns the client may actually use.

### `->filterable(FilterType $type): static`

Allows filtering on the column and sets its value type. The type gates which
operators are accepted — see [Filtering](03-filtering.md).

```php
GridColumn::for('views', 'a.views')->filterable(FilterType::Number);
// accepts =, !=, >, >=, <, <=, isAnyOf, isEmpty, isNotEmpty
// rejects contains, startsWith, …  → HTTP 400
```

### `->sortable(?string $sqlExpr = null): static`

Allows sorting on the column.

```php
GridColumn::for('title', 'a.title')->sortable();
// ORDER BY a.title ASC|DESC
```

Pass an expression to sort by something other than the base mapping:

```php
GridColumn::for('title', 'a.title')->sortable('lower(a.title)');
// ORDER BY lower(a.title) ASC|DESC  — case-insensitive sort
```

The custom sort expression is **trusted** (your code) and is therefore not
validated — never build it from request input. See [Sorting](04-sorting.md).

### `->filterUsing(callable $resolver): static`

Overrides how this column turns a filter item into a SQL condition. The resolver
receives the `MGFilterItem` and returns a `Qb`, or `null` to fall back to the
default mapping for that operator.

```php
// "Empty author" should test the FK id, not the joined name column.
GridColumn::for('authorName', 'au.name')
    ->filterable(FilterType::String)
    ->filterUsing(fn(MGFilterItem $item): ?Qb => match ($item->operator) {
        MGOperator::IS_EMPTY     => Qb::isNull('a.author_id'),
        MGOperator::IS_NOT_EMPTY => Qb::isNotNull('a.author_id'),
        default                  => null,   // everything else → default String behavior
    });
```

This is the escape hatch for any column whose filtering needs special SQL while
keeping the common operators on autopilot. See
[Filtering → per-column overrides](03-filtering.md#per-column-overrides).

---

## `GridSchema`

A collection of columns plus a fallback order.

### `GridSchema::make(GridColumn ...$columns): GridSchema`

Builds the schema from a list of columns. Columns are keyed by their field name.

### `->defaultOrder(string $order): static`

Sets the `ORDER BY` clause used when the request carries no usable sort (empty
`sortModel`, or only unknown/non-sortable fields). Without it, an unsorted request
produces no `ORDER BY` at all.

```php
GridSchema::make(/* … */)->defaultOrder('a.created_at DESC, a.id DESC');
```

A stable default order (include a unique tiebreaker like the primary key) keeps
pagination deterministic across pages.

---

## Whitelist behavior

The schema decides what happens when the request references a field:

| Situation | Filtering | Sorting |
|---|---|---|
| Field declared and enabled | applied | applied |
| Field declared but not enabled for that op | **HTTP 400** | silently skipped |
| Field not in the schema at all | **HTTP 400** | silently skipped |
| Operator not allowed for the column's type | **HTTP 400** | — |

Why the asymmetry? A rejected **filter** is a programming/permission error worth
surfacing. An unknown **sort** is routinely transient (the grid emits sort state
during column reordering, hidden columns, etc.), so it is ignored and the default
order applies instead.

All errors are `MuiGridException` (extends the kernel's `RequestException` → HTTP
400 with a message).

---

## Reusing a schema

Schemas are plain objects with no per-request state — build once and reuse. A
common pattern is a private method on the service:

```php
private function schema(): GridSchema
{
    return GridSchema::make(
        GridColumn::for('title', 'a.title')->filterable(FilterType::String)->sortable(),
        // …
    )->defaultOrder('a.created_at DESC');
}
```

Next: [Filtering](03-filtering.md).
