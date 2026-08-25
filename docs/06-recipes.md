# Recipes

Practical patterns for real grids. All examples use the blog domain from
[Getting started](01-getting-started.md): `articles a`, `authors au`, plus `tags`
and `article_tags` for the many-to-many cases.

---

## Joins with display columns

Filter and sort on a joined column by mapping the grid field to the joined alias:

```php
$repo = ArticleRepository::instance('a')
    ->select('a.id, a.title, au.name author_name')
    ->joinLeft(AuthorRepository::instance('au'), 'au.id = a.author_id');

$schema = GridSchema::make(
    GridColumn::for('title',      'a.title')->filterable(FilterType::String)->sortable(),
    GridColumn::for('authorName', 'au.name')->filterable(FilterType::String)->sortable(),
)->defaultOrder('a.created_at DESC');
```

The client filters/sorts by `authorName`; the SQL uses `au.name`.

---

## "Empty" filters on a foreign key

With a `LEFT JOIN`, an absent relation makes the joined column `NULL`. But testing
the FK id directly is cheaper and clearer. Override just the null operators:

```php
GridColumn::for('authorName', 'au.name')
    ->filterable(FilterType::String)
    ->sortable()
    ->filterUsing(fn(MGFilterItem $i): ?Qb => match ($i->operator) {
        MGOperator::IS_EMPTY     => Qb::isNull('a.author_id'),
        MGOperator::IS_NOT_EMPTY => Qb::isNotNull('a.author_id'),
        default                  => null,   // contains/equals/… → au.name
    });
```

---

## Mapping rows to a resource

Turn flat rows into shaped resources with the mapper argument:

```php
final readonly class ArticleRow
{
    public function __construct(
        public int $id,
        public string $title,
        public ?array $author,
    ) {}

    public static function from(object $r): self
    {
        return new self(
            id: $r->id,
            title: $r->title,
            author: $r->author_id
                ? ['id' => $r->author_id, 'name' => $r->author_name]
                : null,
        );
    }
}

return MuiGrid::wrap($repo, $request, $schema, fn($r) => ArticleRow::from($r));
```

`rows` in the response is now a list of `ArticleRow`. The mapper runs only on the
page that was fetched.

---

## A domain filter outside the grid

Not every filter is a grid column. Scope-style filters (a fixed author, a parent
category, a "mine only" toggle) live as your own request fields and are applied to
the base query — they are not part of the schema:

```php
class ArticleGridRequest extends MuiGridRequest
{
    public function __construct(
        #[Positive] public ?int $authorId = null,
        int $page = 0, int $pageSize = 20,
        #[ListOf(MGSortItem::class)] array $sortModel = [],
        #[Valid] MGFilterModel $filterModel = new MGFilterModel(),
    ) {
        parent::__construct($page, $pageSize, $sortModel, $filterModel);
    }
}

// service
if ($request->authorId) {
    $repo->andWhere(Qb::eq('a.author_id', $request->authorId));
}
```

The grid's own filters are then overlaid on top of this narrowed query.

---

## Multi-column free-text search

A single search box that scans several columns is a domain filter (one input, OR
across columns) — keep it separate from the grid's structured `filterModel`:

```php
// request: add `public ?string $search = null;` (trimmed in the ctor)

if ($request->search) {
    $s = $request->search;
    $m = TextMatch::forRepository($repo);   // same dialect the grid will use
    $repo->andWhere(Qb::clip(Qb::or(
        $m->match('a.title', "%$s%"),
        $m->match('a.body',  "%$s%"),
        $m->match('au.name', "%$s%"),
    )));
}
```

> `TextMatch::forRepository()` reads the driver off the repository, so this box
> stays portable for free — the same reason the grid's own `contains` does. Hard-code
> `Qb::like(..., insensitive: true)` here and the query is PostgreSQL-only.

> Pass the pattern string to each match so every condition gets its own bound
> placeholder. Don't share one bind object across conditions: the count query wraps
> your SELECT, and a reused placeholder breaks native prepared statements.

---

## EXISTS / many-to-many filter

To filter by tags via a join table, use an `EXISTS` subquery built with
`Qb::raw` (a trusted SQL fragment — keep request values out of the string, or
bind them):

```php
if ($request->tagIds) {
    $ids = implode(',', array_map('intval', $request->tagIds)); // sanitized to ints
    $repo->andWhere(Qb::raw(
        "EXISTS (SELECT 1 FROM article_tags at
                 WHERE at.article_id = a.id AND at.tag_id IN ($ids))"
    ));
}
```

For values that aren't trivially sanitizable, build a sub-`Qb` and pass its binds:

```php
$sub = TagRepository::instance('t')->select('t.article_id')->where(Qb::eq('t.slug', $slug));
$repo->andWhere(Qb::raw("a.id IN ({$sub->getSql()})", $sub->getSql('binds')));
```

---

## Recursive CTE (tree) filter

Filtering by a node *and all its descendants* (e.g. a category tree) composes
cleanly — declare the CTE on the repo, then reference it:

```php
$repo->withRecursive('descendants',
    CategoryRepository::instance()
        ->select('id')
        ->where(Qb::eq('id', $request->categoryId))
        ->unionAll(
            CategoryRepository::instance('c')
                ->select('c.id')
                ->joinInner('descendants d', 'c.parent_id = d.id')
        )
);
$repo->andWhere(Qb::raw('a.category_id IN (SELECT id FROM descendants)'));
```

The library's COUNT wrapper keeps the CTE intact, so totals stay correct.

---

## Conditional columns (permission-gated)

Add a column to both the SELECT and the schema only when the caller may see it.
Because the schema is built per request, this is just a conditional:

```php
public function grid(ArticleGridRequest $request, bool $canSeeStats): MuiGridResponse
{
    $repo = ArticleRepository::instance('a')->select(
        'a.id, a.title' . ($canSeeStats ? ', a.views' : '')
    );

    $columns = [
        GridColumn::for('title', 'a.title')->filterable(FilterType::String)->sortable(),
    ];
    if ($canSeeStats) {
        $columns[] = GridColumn::for('views', 'a.views')->filterable(FilterType::Number)->sortable();
    }

    return MuiGrid::wrap($repo, $request, GridSchema::make(...$columns)->defaultOrder('a.id DESC'));
}
```

A user without permission can neither select, filter, nor sort by `views` — it
isn't in their schema, so a filter attempt is a 400 and a sort attempt is ignored.

---

## Stable pagination

Always give `defaultOrder()` a unique tiebreaker so pages don't drift:

```php
->defaultOrder('a.created_at DESC, a.id DESC')
```

Without the `a.id` tiebreaker, rows sharing a `created_at` can reorder between page
fetches, producing duplicates or skips as the user pages.

---

See also: [Schema](02-schema.md) · [Filtering](03-filtering.md) · [Sorting](04-sorting.md) ·
[Requests & responses](05-requests-and-responses.md) · [Upgrading](07-upgrading.md).
