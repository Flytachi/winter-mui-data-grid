# Getting started

This guide builds a complete server-side grid endpoint from scratch and explains
every moving part. The running example is a blog: a list of **articles**, each
written by an **author**.

```
articles                          authors
--------                          -------
id          BIGINT  PK            id    INT  PK
author_id   INT     FK→authors    name  VARCHAR
title       VARCHAR
body        TEXT
views       INT
is_published BOOL
created_at  TIMESTAMP
```

---

## The shape of a grid request

MUI X DataGrid in server mode sends everything the server needs in one JSON body:

```json
{
  "page": 0,
  "pageSize": 25,
  "sortModel": [
    { "field": "views", "sort": "desc" }
  ],
  "filterModel": {
    "logicOperator": "and",
    "items": [
      { "field": "title", "operator": "contains", "value": "winter" }
    ]
  }
}
```

- **`page`** — zero-based page index.
- **`pageSize`** — rows per page.
- **`sortModel`** — ordered list of `{ field, sort }` (`sort` is `asc`/`desc`).
- **`filterModel.logicOperator`** — `and` or `or`, how the items combine.
- **`filterModel.items`** — list of `{ field, operator, value }`.

`field` is always the **grid field name** the frontend knows — never a raw SQL
column. The mapping from field → SQL lives in your schema (next section), so the
client can never reach a column you didn't expose.

---

## Step 1 — the request DTO

Every grid endpoint has a request class extending `MuiGridRequest`. The base class
already declares `page`, `pageSize`, `sortModel` and `filterModel` and they are
hydrated automatically by the Winter request layer. You only add your **own** domain
filters (things that are not grid columns — e.g. a fixed `authorId` scope).

```php
namespace App\Article;

use Flytachi\Winter\Kernel\Http\Request\Validation\ListOf;
use Flytachi\Winter\Kernel\Http\Request\Validation\Positive;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\MuiDataGrid\Entity\MGFilterModel;
use Flytachi\Winter\MuiDataGrid\Entity\MGSortItem;
use Flytachi\Winter\MuiDataGrid\MuiGridRequest;

class ArticleGridRequest extends MuiGridRequest
{
    public function __construct(
        #[Positive]
        public ?int $authorId = null,

        // Re-declare the grid envelope and forward it to the parent.
        int $page = 0,
        int $pageSize = 20,
        #[ListOf(MGSortItem::class)] array $sortModel = [],
        #[Valid] MGFilterModel $filterModel = new MGFilterModel(),
    ) {
        parent::__construct($page, $pageSize, $sortModel, $filterModel);
    }
}
```

> **Why re-declare the envelope params?**
> PHP constructors don't inherit parameters. To accept `page`/`sortModel`/… on the
> child and pass them up, you list them again and call `parent::__construct(...)`.
> Keep the `#[ListOf]` / `#[Valid]` attributes on the re-declared params so the
> hydrator still knows how to build them. See
> [Requests & responses](05-requests-and-responses.md) for the rules and pitfalls.

---

## Step 2 — the schema

The schema declares which grid fields exist, how they map to SQL, and what may be
done with each (filter / sort). It is the **whitelist**.

```php
use Flytachi\Winter\MuiDataGrid\Schema\FilterType;
use Flytachi\Winter\MuiDataGrid\Schema\GridColumn;
use Flytachi\Winter\MuiDataGrid\Schema\GridSchema;

$schema = GridSchema::make(
    GridColumn::for('title',      'a.title')->filterable(FilterType::String)->sortable(),
    GridColumn::for('views',      'a.views')->filterable(FilterType::Number)->sortable(),
    GridColumn::for('authorName', 'au.name')->filterable(FilterType::String)->sortable(),
    GridColumn::for('createdAt',  'a.created_at')->filterable(FilterType::Date)->sortable(),
)->defaultOrder('a.created_at DESC');
```

- `GridColumn::for('title', 'a.title')` — the grid field `title` maps to the SQL
  expression `a.title`.
- `->filterable(FilterType::String)` — allow filtering; only string operators are
  accepted for this column.
- `->sortable()` — allow sorting by `a.title`.
- `->defaultOrder(...)` — used when the request carries no usable sort.

More in [Schema & columns](02-schema.md).

---

## Step 3 — the service

You build the base query (SELECT, JOINs, business WHERE). `MuiGrid::wrap()` then
layers the request's filters, sorting and pagination on top, runs the COUNT and
the page query, and returns the response.

```php
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\MuiDataGrid\MuiGrid;
use Flytachi\Winter\MuiDataGrid\MuiGridResponse;

class ArticleService
{
    public function grid(ArticleGridRequest $request): MuiGridResponse
    {
        $repo = ArticleRepository::instance('a')
            ->select('a.id, a.title, a.views, a.created_at, au.name author_name')
            ->joinLeft(AuthorRepository::instance('au'), 'au.id = a.author_id')
            ->where(Qb::eq('a.is_published', true));

        // your own domain filter (not a grid column)
        if ($request->authorId) {
            $repo->andWhere(Qb::eq('a.author_id', $request->authorId));
        }

        return MuiGrid::wrap($repo, $request, $this->schema());
    }

    private function schema(): GridSchema
    {
        return GridSchema::make(
            GridColumn::for('title',      'a.title')->filterable(FilterType::String)->sortable(),
            GridColumn::for('views',      'a.views')->filterable(FilterType::Number)->sortable(),
            GridColumn::for('authorName', 'au.name')->filterable(FilterType::String)->sortable(),
            GridColumn::for('createdAt',  'a.created_at')->filterable(FilterType::Date)->sortable(),
        )->defaultOrder('a.created_at DESC');
    }
}
```

> **Overlay model.** The library never invents your SELECT or JOINs — you stay in
> full control of the query. It only *appends* `andWhere()` for the filters,
> *sets* `orderBy()` for the sort, and applies `LIMIT/OFFSET` + `COUNT`. This is
> why anything expressible in SQL (CTEs, subqueries, computed columns) just works.

---

## Step 4 — the controller

```php
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Route\Annotation\PostMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;

#[RequestMapping('articles')]
class ArticleController
{
    public function __construct(private ArticleService $service) {}

    #[PostMapping]
    public function grid(
        #[RequestJson, Valid] ArticleGridRequest $request
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->grid($request)->toArray()
        );
    }
}
```

A grid is a `POST` (the filter/sort model is a JSON body, not query params).

---

## Step 5 — wiring the frontend

In MUI X DataGrid server mode, push the grid state to your endpoint and feed the
response back:

```tsx
const [rows, setRows] = useState([]);
const [rowCount, setRowCount] = useState(0);
const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });
const [sortModel, setSortModel] = useState([]);
const [filterModel, setFilterModel] = useState({ items: [] });

useEffect(() => {
  fetch('/articles', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      page: paginationModel.page,
      pageSize: paginationModel.pageSize,
      sortModel,
      filterModel,
    }),
  })
    .then(r => r.json())
    .then(({ rowCount, rows }) => { setRowCount(rowCount); setRows(rows); });
}, [paginationModel, sortModel, filterModel]);

<DataGrid
  rows={rows}
  rowCount={rowCount}
  paginationMode="server"
  sortingMode="server"
  filterMode="server"
  paginationModel={paginationModel}
  onPaginationModelChange={setPaginationModel}
  onSortModelChange={setSortModel}
  onFilterModelChange={setFilterModel}
/>
```

The grid's `field` values (column `field` props) must match the field names you
declared in the schema. The library validates that match for filtering and
silently ignores unknown sort fields.

---

## What you get for free

- **Whitelist security** — only declared, enabled fields can be filtered/sorted.
- **Operator gating** — a `Number` column refuses `contains`; a `String` column
  refuses `>`. Bad input → HTTP 400, never a malformed query.
- **SQL-injection safety** — all values are parameterized; field names come from
  your schema, not the request.
- **One COUNT + one page query**, delegated to the framework's paginator.

Next: [Schema & columns](02-schema.md).
