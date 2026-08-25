# Requests & responses

This page covers the request DTO you extend, the small entity DTOs the request is
made of, and the response object you return.

---

## `MuiGridRequest`

The base request. It declares the grid envelope and is hydrated by the Winter request
layer from the JSON body.

```php
class MuiGridRequest
{
    public function __construct(
        #[Min(0)]            public readonly int $page = 0,
        #[Min(1), Max(10000)] public readonly int $pageSize = 20,
        #[ListOf(MGSortItem::class)] public readonly array $sortModel = [],
        #[Valid] public readonly MGFilterModel $filterModel = new MGFilterModel(),
    ) {}

    public function offset(): int;   // $page * $pageSize
}
```

- All properties are **promoted and `readonly`** — a parsed request is immutable.
- `sortModel` is a list of [`MGSortItem`](#mgsortitem), hydrated via `#[ListOf]`.
- `filterModel` is a nested [`MGFilterModel`](#mgfiltermodel), validated via
  `#[Valid]`. It is **non-nullable** with an empty default — an omitted
  `filterModel` becomes an empty model; an explicit `"filterModel": null` is a
  400 (clients should omit it or send an object).
- `offset()` is a convenience for manual pagination; `MuiGrid::wrap()` uses it
  internally.

You rarely use `MuiGridRequest` directly — you extend it.

### Extending it

Add your own domain filters, then re-declare the envelope and forward it:

```php
class ArticleGridRequest extends MuiGridRequest
{
    public function __construct(
        #[Positive] public ?int $authorId = null,   // your filter
        public ?string $search = null,              // your filter

        int $page = 0,
        int $pageSize = 20,
        #[ListOf(MGSortItem::class)] array $sortModel = [],
        #[Valid] MGFilterModel $filterModel = new MGFilterModel(),
    ) {
        parent::__construct($page, $pageSize, $sortModel, $filterModel);
        $this->search = $this->search !== null ? trim($this->search) : null;
    }
}
```

**Rules and pitfalls:**

1. **Re-declare the envelope params.** Constructor parameters are not inherited;
   list `page`/`pageSize`/`sortModel`/`filterModel` again and pass them to
   `parent::__construct()`.

2. **Keep the attributes on re-declared params.** `#[ListOf(MGSortItem::class)]`
   on `$sortModel` and `#[Valid]` on `$filterModel` must stay, or the hydrator
   won't build the nested types.

3. **`filterModel` is non-nullable.** Declare it as
   `MGFilterModel $filterModel = new MGFilterModel()` — **not**
   `?MGFilterModel = null`. Passing `null` up to the non-nullable parent is a
   `TypeError`.

4. **Don't make the child a `readonly class`.** The base uses *per-property*
   readonly, not a readonly class, precisely so a child can mutate its **own**
   non-readonly props in the constructor body (e.g. `$this->search = trim(...)`).
   A `readonly class` would forbid that and force all properties immutable.

5. **Your own params can carry any constraints** — `#[Positive]`, `#[Size]`, etc.
   They're validated like any Winter request field.

---

## Entity DTOs

The request is composed of three small readonly DTOs. You usually only touch them
inside a `filterUsing()` resolver, but here's the full shape.

### `MGSortItem`

```php
readonly class MGSortItem
{
    public string $field;   // grid field name
    public string $sort;    // 'asc' | 'desc'   (#[In] validated)

    public function isDesc(): bool;
}
```

### `MGFilterItem`

```php
readonly class MGFilterItem
{
    public string     $field;     // grid field name
    public MGOperator $operator;  // backed enum, cast from the request string
    public mixed      $value;     // the client-sent value
}
```

`operator` is cast straight to the `MGOperator` enum during hydration; an unknown
operator string fails fast with a request error.

### `MGFilterModel`

```php
readonly class MGFilterModel
{
    /** @var MGFilterItem[] */
    public array  $items;          // #[ListOf(MGFilterItem::class)]
    public string $logicOperator;  // 'and' | 'or'  (#[In] validated, default 'and')

    public function isOr(): bool;
}
```

### `MGOperator`

A string-backed enum of every supported operator (`CONTAINS = 'contains'`, …).
It also knows how to render itself into SQL:

```php
MGOperator::CONTAINS->toQb('a.title', 'winter', TextMatch::ILike);  // a.title ILIKE %winter%
MGOperator::GTE->toQb('a.views', 1000, $mode);                      // a.views >= :v
```

The third argument is the resolved [`TextMatch`](03-filtering.md#database-support)
mode — only the four case-insensitive string operators consult it; the rest render
the same on every engine. `toQb()` is what the default (non-overridden) filtering
uses, and a `filterUsing()` resolver receives that same mode as its **second
argument**, so it can hand it straight back:

```php
->filterUsing(fn(MGFilterItem $i, TextMatch $m): ?Qb => $someCondition
    ? $i->operator->toQb('coalesce(a.nick, a.name)', $i->value, $m)
    : null)
```

---

## `MuiGridResponse`

What `MuiGrid::wrap()` returns.

```php
final readonly class MuiGridResponse implements JsonSerializable
{
    public int   $rowCount;   // total rows matching the filter (ignores paging)
    public array $rows;       // current page, after the optional mapper

    public function toArray(): array;   // ['rowCount' => int, 'rows' => array]
}
```

- `rowCount` drives the DataGrid's pager (total count, not the page size).
- `rows` is the current page. If you passed a mapper to `wrap()`, each row has
  already been transformed.
- It implements `JsonSerializable`, so you can return it directly or call
  `toArray()`:

```php
return ResponseEntity::ok($this->service->grid($request)->toArray());
// or, since it's JsonSerializable:
return ResponseEntity::ok($this->service->grid($request));
```

Both serialize to:

```json
{ "rowCount": 134, "rows": [ /* … */ ] }
```

---

## Mapping rows

The fourth argument to `MuiGrid::wrap()` is an optional per-row transformer —
ideal for turning flat DB rows into response resources:

```php
return MuiGrid::wrap(
    $repo,
    $request,
    $schema,
    fn(object $row) => ArticleResource::from($row),
);
```

The mapper runs on the **current page only** (not the whole table), after the
query, before the response is assembled. See [Recipes](06-recipes.md) for more.

Next: [Recipes](06-recipes.md).
