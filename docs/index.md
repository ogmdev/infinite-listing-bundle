# Infinite Listing Bundle

## Installation

```bash
composer require ogmdev/infinite-listing-bundle
```

Without Symfony Flex, register `Ogmdev\InfiniteListingBundle\OgmdevInfiniteListingBundle`, add the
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

Then clear the cache. The one left by the installation can serve a list of controllers without those
of Symfony UX: neither Turbo nor the listing would start.

```bash
php bin/console cache:clear
```

## Configuration

```yaml
ogmdev_infinite_listing:
    batch_size: 25            # rows per batch, 1 to 200
    until_max_rows: 500       # rows a reload may render in one response
    count_total: false        # true runs a COUNT on a full page load, never on a fragment
    cursor_secret: '%kernel.secret%'
    virtualization:
        enabled: false
        overscan: 8
        estimated_row_height: 48
```

Every setting but `cursor_secret` and `until_max_rows` can be overridden per listing, and every
setting reads an environment variable: `batch_size: '%env(int:LISTING_BATCH_SIZE)%'`.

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
  declares its nullability, `new Column('COALESCE(…)', nullable: false)`, and its `type` only when
  the ORM hydrates it as an object, as a typed DQL function does.
- MySQL and MariaDB read a `smallfloat` back rounded, so a sort on one is refused there: map the
  column as `float` or `decimal`. A computed expression over such a column is not detected.
- `nulls: Nulls::Last` (the default) or `Nulls::First` places the `NULL`s identically on every
  database, in both directions.
- The query selects its root entity first. Its ordering and its bounds are replaced by the keyset.
  A batch counts SQL rows, so a joined to-many collection must not multiply them. Selected without a
  `WITH` condition, it is refused by an exception: load it from the entities of the batch instead. A
  condition must keep one row per entity, as a translation in one locale does. Joined only to filter,
  it needs `distinct()` or `groupBy()` as soon as several of its rows can match, otherwise entities
  are skipped without an error; an `EXISTS` subquery needs neither.
- Implement `RowsDecorator` as well to turn a batch of entities into rows (a running balance, a
  view object).
- `singleRowRecords: false` on `#[AsInfiniteListing]` tells that a record renders several rows of the
  table: `aria-rowcount` and `aria-rowindex`, which would be wrong, are left out. Such a listing does
  not virtualize, whatever `virtualization.enabled` says, and `virtualize: true` on it is refused: a
  virtualized record is one element carrying `infinite_listing_row_attributes`.
- `sortParameter`, `directionParameter`, `cursorParameter` and `untilParameter` rename the query
  parameters, `sort`, `direction`, `cursor` and `until` by default.
- The cursor is signed, not encrypted: anyone can read in it the sort values and the identifier of
  the last row. Do not sort on a value the user must not see.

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
| Page | any other request, a frame of the application or a form redirected by Turbo included; a cursor in its URL is ignored | the page, the first batch read with one extra row, a `COUNT` only with `count_total` |
| Batch | `Turbo-Frame: {name}-next` | `200 text/vnd.turbo-stream.html`, never a `COUNT` |
| Batch with an unreadable, forged or other-sort cursor, or one issued before the columns of the sort changed | `InvalidCursorException` | `422` |
| Reload of the loaded rows | `Turbo-Frame: {name}-next` and `?until={cursor}` | one `update` stream of every row up to that cursor |

A Symfony form in the context is rendered as its view, as `AbstractController::render()` does, and a
submitted and invalid one answers the page with a `422`. A batch keeps its `200`.

Two listings on one page need distinct sort and direction parameters. Render both views on the page,
and answer a batch with the listing it targets:

```php
#[AsInfiniteListing('contacts', defaultSort: 'name', sortParameter: 'contacts_sort', directionParameter: 'contacts_direction')]
```

```php
if ($contacts->fragment) {
    return $responder->respond($contacts, null, 'agencies/show.html.twig', 'contacts/_listing.html.twig');
}

$context = $agencies->fragment ? [] : ['contacts' => $responder->view($contacts)];

return $responder->respond($agencies, null, 'agencies/show.html.twig', 'agencies/_listing.html.twig', $context);
```

```twig
{{ include('agencies/_listing.html.twig') }}
{{ include('contacts/_listing.html.twig', {listing: contacts}) }}
```

## Templates

One template serves the page and the batches. It extends `@OgmdevInfiniteListing/listing.html.twig` and
fills two blocks:

```twig
{# agencies/_listing.html.twig #}
{% extends '@OgmdevInfiniteListing/listing.html.twig' %}

{% block head -%}
    {{ include('@OgmdevInfiniteListing/_sort_header.html.twig', {key: 'name', label: 'Name'}) }}
    {{ include('@OgmdevInfiniteListing/_sort_header.html.twig', {key: 'city', label: 'City'}) }}
{%- endblock %}

{% block row -%}
    <tr {{ infinite_listing_row_attributes(listing, loop.index0) }}>
        <td>{{ row.name }}</td>
        <td>{{ row.city ?? '—' }}</td>
    </tr>
{%- endblock %}
```

The page includes it: `{{ include('agencies/_listing.html.twig') }}`. Other blocks: `listing`,
`before_table`, `table`, `caption`, `head_row`, `rows`, `spacer`, `empty`, `pager`, `status`,
`after_table`, `stream`. The blocks rendered more than once, `listing_attributes`, `row_list`, `row`
and `next_frame`, come from `@OgmdevInfiniteListing/_blocks.html.twig`. A layout made of `div role="table"` overrides `table`,
`spacer` and `row` (the demo's `documents` listing does), and passes `element: 'div'` to the sort
header. An override of `listing` keeps the `content` target around the table or the empty message: a
reload of an empty list replaces what it holds.

The content of a Twig component does not see the blocks of the listing. Render them before it:

```twig
{% block table %}
    {% set row_list %}{{ block('row_list') }}{% endset %}
    <twig:Table>
        <tbody id="{{ listing.rowsId }}" {{ stimulus_target('@ogmdev/infinite-listing-bundle/listing', 'rows') }}>{{ row_list }}</tbody>
    </twig:Table>
{% endblock %}
```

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
| `locale` | the translator's locale as a BCP 47 tag (`fr-FR`) | |
| `messages` | every plural form of the two announcements, from the translations | |

- `aria-busy` is set on the listing while a batch loads.
- The `role="status"` region announces « 50 lignes chargées », or « 50 lignes chargées sur 596 » once
  the total is known.
- A network error or a server error shows the message, a `role="alert"`, and the « Réessayer »
  button; a `401`, or a redirect to another page, reloads the page, or shows that failure when the
  page has been reloaded less than a minute before. Once « Réessayer » is pressed, the focus moves to
  the pager; after that failure or a `422` it reloads the page, which gives a fresh cursor.
- Events: `{name}:loaded`, `{name}:busy`, `{name}:failed`. Dispatching `{name}:reload` on `window`
  reloads the loaded rows in one response, for instance after an edit that moves a row: up to
  `until_max_rows`, after which the list goes on by batches. An empty list fetches its page and
  takes its table and its pager; what `before_table` and `after_table` hold stays as it is.
- With `virtualize`, rows are kept as HTML in memory, two spacers hold the height and only the rows
  in view, plus the overscan, stay in the DOM.
- A Turbo Stream whose `target` is a row (`{name}-row-{id}`), or an element with an `id` inside a
  row, also reaches the virtualized rows out of the DOM, and its change survives the scroll. With
  `targets`, or from your own JavaScript, a change reaches the rows in the DOM only and is lost once
  they leave it.
- A page refreshed by morphing starts the list again from its first batch.
- No smooth scrolling, no animation.
- A return through the history is served by Turbo's page cache: the rows already loaded and the
  scroll position come back, and the list goes on from there. A virtualized list, whose rows live in
  memory, comes back on its first batch, with the rows your streams edited or removed since; a
  row they inserted is not kept. A page marked `turbo-cache-control: no-cache` is not in that cache: it
  comes back on its first batch.

## Authentication

When the session has ended, a batch redirected to a login page of the application reloads the page,
which leads to that login: nothing to configure.

A redirect to an identity provider on another origin cannot be followed by `fetch`, and the batch
fails. Wrap the firewall's entry point so that a batch gets a `401` instead, which the controller
turns into a reload. Any other request, a form included, goes to the wrapped entry point:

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

A name ending in `-next` is therefore reserved to the pagers: do not give it to a frame of yours.

Since Symfony 8.2, an entry point may also implement `ReAuthenticationEntryPointInterface`. The
wrapper does not, so name yours next to it:

```yaml
            re_authentication_entry_point: App\Security\KeycloakEntryPoint
```

## Sylius grids

With `sylius/grid-bundle` 1.16 installed, the `ogmdev_infinite_listing/doctrine_orm` driver keeps the
grid's filters and sorting and serves batches by keyset:

```php
$gridBuilder->setDriver('ogmdev_infinite_listing/doctrine_orm');
$gridBuilder->setDriverOption('listing', 'media');
```

`GridListingResponder::respond($request, 'app_media', 'media/index.html.twig')` answers the page and
the batches; `@OgmdevInfiniteListing/sylius/grid.html.twig` renders the enabled fields. A keyset sorts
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

The value of a mapped field enters the cursor and returns to the query through its Doctrine type,
so a UUID stored as text or as binary, or a custom type, compares as it is stored. The value of a
computed expression travels as the database returned it. The cursor is base64url JSON signed with
HMAC-SHA256: it carries the listing, the sort, the direction, a fingerprint of the sort columns, the
values of the last row, its identifier and its position, which gives `aria-rowindex`.

## Remote desktops (Citrix and the like)

The CPU is shared, every repaint is sent as an encoded image, and a response is paid twice: on the
wire and in the parser.

- **Compress the stream type.** Add `text/vnd.turbo-stream.html` to nginx's `gzip_types`: without
  it a batch leaves raw.
- Keep batches small: several small responses are better than one large one. The default is 25.
- Count DOM nodes, not only bytes: turn `virtualize` on for long lists or heavy rows.

## Backward compatibility

Covered by the version number:

- the PHP classes and interfaces, but for what is marked `@internal`: `ListingRequest`,
  `ListingView` and the responders are received, not built;
- the configuration, the attributes and their arguments, the Sylius driver and its options;
- the path of the templates, the name of their blocks, `infinite_listing_row_attributes`;
- the HTML ids, the `data-*` attributes named under [Templates](#templates), the Stimulus values and
  the events;
- the keys of the `ogmdev_infinite_listing` translation domain, not their wording.

Not covered: the format of the cursor, the service ids, `infinite_listing_status_messages`,
`INFINITE_LISTING_ROW`, the JavaScript modules other than the controller.

Until 1.0, a minor version (0.2) may break one of these, and the changelog says so; a patch version
(0.1.1) does not.
