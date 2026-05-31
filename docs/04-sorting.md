# Sorting

A sort request is an ordered list of `{ field, sort }`:

```json
{
  "sortModel": [
    { "field": "views",     "sort": "desc" },
    { "field": "title",     "sort": "asc" }
  ]
}
```

Multiple entries produce a multi-column `ORDER BY` in the given order:

```sql
ORDER BY a.views DESC, a.title ASC
```

`sort` is `asc` or `desc` (case-insensitive). Any other value is rejected at
hydration; a missing direction defaults to ascending.

---

## Enabling sort on a column

A column is sortable only if you say so:

```php
GridColumn::for('title', 'a.title')->sortable();          // ORDER BY a.title …
GridColumn::for('body',  'a.body');                        // not sortable
```

Requesting a sort on a field that is unknown or not sortable is **silently
ignored** — the grid frequently emits transient sort state (column reordering,
hidden columns), and failing the whole request for that would be hostile. When no
usable sort remains, the schema's `defaultOrder()` is used.

---

## Custom sort expressions

`->sortable($expr)` lets a column sort by an expression different from its base
mapping. Useful for case-insensitive sorts, computed values, or natural ordering.

```php
// case-insensitive
GridColumn::for('title', 'a.title')->sortable('lower(a.title)');

// sort by a computed/derived expression
GridColumn::for('fullName', "au.first || ' ' || au.last")
    ->sortable("au.last, au.first");

// strip a trailing number for "natural-ish" ordering (PostgreSQL)
GridColumn::for('code', 'a.code')->sortable("regexp_replace(a.code, '\\d+$', '')");
```

The library appends only the direction:

```sql
ORDER BY lower(a.title) DESC
```

> **The sort expression is trusted.** It is part of your code, so it is **not**
> validated or escaped. Never construct it from request input. (Grid field names
> from the request are validated; the SQL you map them to is your responsibility.)

The filter mapping and the sort expression are independent: a column can filter on
`a.title` while sorting on `lower(a.title)`.

---

## Default order

Set a fallback so an unsorted request is still deterministic:

```php
GridSchema::make(/* … */)->defaultOrder('a.created_at DESC, a.id DESC');
```

Include a unique tiebreaker (typically the primary key). Without one, rows with
equal sort values can shift between pages, causing duplicates or gaps as the user
pages through — the classic unstable-pagination bug.

The default applies whenever the request leaves no usable sort: empty `sortModel`,
or a model that references only unknown/non-sortable fields.

---

## How the order is built

For each entry in `sortModel`, in order:

1. Look up the field in the schema.
2. Skip it if unknown or not sortable.
3. Emit `<sortExpr or base sql> <ASC|DESC>`.

If the resulting list is empty, fall back to `defaultOrder()`; if that is also
unset, no `ORDER BY` is emitted.

Next: [Requests & responses](05-requests-and-responses.md).
