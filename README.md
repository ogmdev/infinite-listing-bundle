# Infinite Listing Bundle

Infinite scroll listings for Symfony, without npm and without a build step:

- a **keyset cursor** that stays correct on nullable and duplicated sort columns, on MySQL, MariaDB,
  PostgreSQL and SQLite alike;
- **Turbo Streams** batches behind a lazy `<turbo-frame>` sentinel, with the filters and the sort
  kept in the URL;
- a **Stimulus controller** served by AssetMapper: loading, failure and retry states, a reload on
  `401`, an `aria-live` announcement, and an optional **virtualization** that keeps the DOM bounded;
- neutral **Twig templates** overridable block by block, without a single CSS class or inline style;
- an optional **sylius/grid-bundle** driver that keeps the grid's filters and sorting and replaces
  Pagerfanta by the keyset.

Requirements: PHP 8.4, Symfony 8.1, Doctrine ORM 3.5, Symfony UX Turbo and StimulusBundle 3.6.

## Installation

```bash
composer require ogmdev/infinite-listing-bundle
```

Without Symfony Flex, register `Ogmdev\InfiniteListingBundle\InfiniteListingBundle`, add the
controller to `assets/controllers.json` and require the JavaScript packages:

```json
"@ogmdev/infinite-listing-bundle": {
    "listing": { "enabled": true, "fetch": "eager" }
}
```

```bash
php bin/console importmap:require @tanstack/virtual-core@3.19.11
```

`@tanstack/virtual-core` is loaded on demand, by a listing that virtualizes only.

## Configuration

```yaml
infinite_listing:
    batch_size: 25            # rows per batch, 1 to 200
    until_max_rows: 500       # rows a reload may render in one response
    count_total: false        # true runs a COUNT on a full page load, never on a fragment
    cursor_secret: '%kernel.secret%'
    virtualization:
        enabled: false
        overscan: 8
        estimated_row_height: 48
```

Every setting but the secret can be overridden per listing.

## Declaring a listing

A listing is a service implementing `ListingSource`, described by attributes:

```php
use Ogmdev\InfiniteListingBundle\Attribute\{AsInfiniteListing, Column, SortKey};
use Ogmdev\InfiniteListingBundle\Listing\{Direction, ListingSource, Nulls};

#[AsInfiniteListing('agencies', defaultSort: 'name', virtualize: true)]
#[SortKey('name', 'a.name')]
#[SortKey('city', ['a.city', 'a.name'])]
#[SortKey('updated', 'a.updatedAt', defaultDirection: Direction::Desc)]
#[SortKey('date', [new Column('COALESCE(d.documentDate, d.depositedAt)', nullable: false), 'd.depositedAt'])]
final readonly class AgencyListing implements ListingSource
{
    public function __construct(private AgencyRepository $agencies) {}

    public function queryBuilder(?object $criteria): QueryBuilder
    {
        return $this->agencies->filtered($criteria);
    }
}
```

- The name prefixes every HTML id (`agencies-rows`, `agencies-next`, `agencies-row-{id}`) and every
  event (`agencies:loaded`). It matches `^[a-z][a-z0-9-]*$` and is unique.
- The sort keys are the only sorts accepted; an unknown sort or direction falls back to the default.
- `defaultDirection` on `#[AsInfiniteListing]` (`Direction::Asc` unless set) is not only that of the
  default sort: every `#[SortKey]` without one of its own inherits it. It applies to a URL without
  a direction and to the link of a column not currently sorted; the sorted column's link reverses.
- A listing set to `Direction::Desc` for its date sort thus also sorts labels and amounts descending
  on the first click. Declare `defaultDirection: Direction::Asc` on those keys, or leave the listing
  ascending and put `Direction::Desc` on the date key only, as `updated` does above.
- Ties are broken by the identifier of the root entity, which must be a single column (an integer,
  a string or a UUID).
- A mapped path reads its Doctrine type and nullability from the mapping. A computed expression
  declares them: `new Column('COALESCE(…)', type: 'datetime_immutable', nullable: false)`.
- `nulls: Nulls::Last` (the default) or `Nulls::First` places the `NULL`s identically on every
  database, in both directions.
- The query selects its root entity first. Its ordering and its bounds are replaced by the keyset.
  A fetch join of a to-many collection is not supported: a batch would cut a collection.
- Implement `RowsDecorator` as well to turn a batch of entities into rows (a running balance, a
  view object).

## Controller

```php
#[Route('/agencies', name: 'agencies')]
public function index(
    #[MapListing(AgencyListing::class)] ListingRequest $listing,
    #[MapQueryParameter] ?string $q,
    ListingResponder $responder,
): Response {
    $filter = new AgencyFilter($q);

    return $responder->respond($listing, $filter, 'agencies/index.html.twig', 'agencies/_listing.html.twig', ['q' => $q], $filter->isActive());
}
```

The same action answers the full page and every batch:

| Request | Detected by | Response |
|---|---|---|
| Page | neither `Turbo-Frame` nor a stream `Accept` | the page, the first batch read with one extra row, a `COUNT` only with `count_total` |
| Batch | `Turbo-Frame: {name}-next`, or `Accept` containing `text/vnd.turbo-stream.html` | `200 text/vnd.turbo-stream.html`, never a `COUNT` |
| Unreadable, forged or other-sort cursor | | `422` |
| Reload of the loaded rows | `?until={cursor}` | one `update` stream of every row up to that cursor |

## Templates

One template serves the page and the batches. It extends `@InfiniteListing/listing.html.twig` and
fills two blocks:

```twig
{# agencies/_listing.html.twig #}
{% extends '@InfiniteListing/listing.html.twig' %}

{% block head -%}
    {{ include('@InfiniteListing/_sort_header.html.twig', {key: 'name', label: 'Name'}) }}
    {{ include('@InfiniteListing/_sort_header.html.twig', {key: 'city', label: 'City'}) }}
{%- endblock %}

{% block row -%}
    <tr {{ listing_row_attributes(listing, loop.index0) }}>
        <td>{{ row.name }}</td>
        <td>{{ row.city ?? '—' }}</td>
    </tr>
{%- endblock %}
```

The page includes it: `{{ include('agencies/_listing.html.twig') }}`. Other blocks: `listing`,
`before_table`, `table`, `caption`, `head_row`, `rows`, `spacer`, `empty`, `pager`, `status`,
`after_table`, `stream`, `next_frame`. A layout made of `div role="table"` overrides `table`,
`spacer` and `row` (the demo's `documents` listing does), and passes `element: 'div'` to the sort
header.

Filters, search and sort are plain GET forms and links: the state lives in the URL and the list
restarts from its first batch. The sentinel is a `<turbo-frame loading="lazy">` placed after the
table, since a frame cannot live in a `<tbody>`.

The bundle renders no class and no `style` attribute. Style its data attributes:
`[data-infinite-listing]`, `[data-infinite-listing-status]`, `[data-infinite-listing-pager]`,
`[data-infinite-listing-empty]`, `[data-sort-state]`, `[aria-busy="true"]`.

## The total

A keyset does not need the total, and a `COUNT` grows with the table: at a million rows, it took
34 ms on SQLite to 285 ms on MySQL, against 0.4 ms at most for the batch. It is off by default.

The total is still exact, without a `COUNT`, when the list fits in its first batch and once the last
batch is loaded. Until then `aria-rowcount` is `-1`, the ARIA value for an unknown count.

Set `count_total: true`, or `countTotal: true` on a listing, to announce the total from the second
batch on. Every full page load whose first batch has a next one then pays the `COUNT`, a change of
sort or filter included.

## The Stimulus controller

`@ogmdev/infinite-listing-bundle/listing`, wired by the template:

| Value | Default | |
|---|---|---|
| `prefix` | | the listing name |
| `total` | `-1` | `-1` until it is known |
| `loaded` | | rows rendered with the page |
| `virtualize`, `overscan`, `estimatedRowHeight` | from the configuration | |
| `messages`, `locale` | from the translations | |

- `aria-busy` is set on the listing while a batch loads.
- The `role="status"` region announces « 50 lignes chargées », or « 50 lignes chargées sur 596 » once
  the total is known.
- A network error or a server error shows the message and the « Réessayer » button; a `401`
  reloads the page.
- Events: `{name}:loaded`, `{name}:busy`, `{name}:failed`. Dispatching `{name}:reload` on `window`
  reloads every loaded row in one response, for instance after an edit that moves a row.
- With `virtualize`, rows are kept as HTML in memory, two spacers hold the height and only the rows
  in view, plus the overscan, stay in the DOM.
- No smooth scrolling, no animation. Turbo's page cache gets the first batch back, so a return
  through the history shows a working list.

## Authentication

A batch is a `fetch`: redirected to an identity provider, it fails silently. Wrap the firewall's
entry point so that a fragment gets a `401` instead, which the controller turns into a reload:

```yaml
services:
    app.listing_entry_point:
        class: Ogmdev\InfiniteListingBundle\Security\FragmentUnauthorizedEntryPoint
        arguments: ['@App\Security\KeycloakEntryPoint']

security:
    firewalls:
        main:
            entry_point: app.listing_entry_point
```

## Sylius grids

With `sylius/grid-bundle` 1.16 installed, the `infinite_listing/doctrine_orm` driver keeps the
grid's filters and sorting and serves batches by keyset:

```php
$gridBuilder->setDriver('infinite_listing/doctrine_orm');
$gridBuilder->setDriverOption('listing', 'media');
```

`GridListingResponder::respond($request, 'app_media', 'media/index.html.twig')` answers the page and
the batches; `@InfiniteListing/sylius/grid.html.twig` renders the enabled fields. A keyset sorts
every field in one direction. A Sylius Resource `Index` operation renders the page only: serve the
grid from a controller using the responder.

## Keyset and NULLs

MySQL, MariaDB and SQLite sort `NULL` lowest, PostgreSQL highest, and neither MySQL nor DQL knows
`NULLS FIRST/LAST`.

When the leading column of the sort is nullable, the bundle reads it in two segments: the rows
where it holds a value, then the rows where it is `NULL` (the other way round with
`Nulls::First`). Each segment is one query in the plain order of an index on `(x, …, id)`, without
`CASE`. A batch whose first segment returns fewer rows than it needs reads the next one too: the
batch that crosses from one segment to the other, and, with `Nulls::First`, the first batch when
fewer `NULL`s than a batch exist. The placement of the `NULL`s is then free on every database.

A nullable column further in the sort follows the platform: when the requested placement is the
native one, the `ORDER BY` stays plain; otherwise a hidden `CASE WHEN x IS NULL THEN 1 ELSE 0 END`
key comes before it, and no index serves that order.

Within a segment, the seek condition is built from boolean predicates, column by column, ending on
the identifier, and opens with a redundant bound on the leading column:

```
x >= :x AND ((x > :x) OR (x = :x AND (… OR id > :id)))
```

A database does not turn the disjunction into an index range: alone, it would read every row
before the cursor, as an `OFFSET` does. The bound starts the index scan at the cursor, so a batch
costs the same at any depth. MySQL and MariaDB also seek within the rows that share the leading
value; PostgreSQL and SQLite filter them.

On PostgreSQL and SQLite, the condition is therefore a row comparison whenever the segment allows
it, which an index on `(x, …, id)` turns into a range starting within those rows:

```
(x, …, id) > (:x, …, :id)
```

It applies when every column of the segment is a field of the listed entity that cannot be `NULL`;
the leading column qualifies even when it is nullable, since its `NULL`s are read apart. A nullable
column further in the sort, a computed expression, a column of a joined entity and an entity with
joined table inheritance keep the condition above: a batch then reads at most the rows sharing the
cursor's leading value, so lead with a selective column for a long list.

DQL has no row comparison: the bundle registers the `INFINITE_LISTING_ROW` function on every entity
manager of DoctrineBundle. An entity manager created otherwise keeps the condition above.

Each value is bound with the binding type of its column's Doctrine type, so a UUID stored as text
or as binary compares as it is stored. The cursor is base64url JSON signed with HMAC-SHA256: it
carries the listing, the sort, the direction, the values of the last row, its identifier and its
position, which gives `aria-rowindex`.

## Remote desktops (Citrix and the like)

The CPU is shared, every repaint is sent as an encoded image, and a response is paid twice: on the
wire and in the parser.

- **Compress the stream type.** Add `text/vnd.turbo-stream.html` to nginx's `gzip_types`: without
  it a batch leaves raw. One such omission cost 2.2 MB per batch of fifty rows.
- Keep batches small: several small responses are better than one large one. The default is 25.
- Count DOM nodes, not only bytes: turn `virtualize` on for long lists or heavy rows. Without it, a
  measured list fell to 30 fps at 100 heavy rows and 3 fps at 750.

## Development

```bash
composer update
php tests/Application/bin/console importmap:install
vendor/bin/phpunit                       # SQLite; set DATABASE_URL for MySQL, MariaDB or PostgreSQL
composer phpstan && composer cs && composer rector
node --test tests/js/
```

End to end, against the demo application:

```bash
php tests/Application/bin/console demo:fixtures
php -S 127.0.0.1:8765 -t tests/Application/public tests/Application/public/index.php
cd tests/e2e && npm ci && npx playwright test
```

## License

MIT
