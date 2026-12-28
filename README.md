# Infinite Listing Bundle

Infinite scroll listings for Symfony, without npm and without a build step:

- a **keyset cursor** that stays correct on nullable and duplicated sort columns, on MySQL, MariaDB,
  PostgreSQL and SQLite alike;
- **Turbo Streams** batches behind a lazy `<turbo-frame>` sentinel, with the filters and the sort
  kept in the URL;
- a **Stimulus controller** served by AssetMapper: loading, failure and retry states, a page
  reload when the session has ended, an `aria-live` announcement, and an optional **virtualization**
  that keeps the DOM bounded;
- neutral **Twig templates** overridable block by block, without a single CSS class or inline style;
- an optional **sylius/grid-bundle** driver that keeps the grid's filters and sorting and replaces
  Pagerfanta by the keyset.

Requirements: PHP 8.4, Symfony 7.4 or 8.1, Doctrine ORM 3.5 and DBAL 4, Symfony UX Turbo and
StimulusBundle 3.6, Turbo 8.

## Installation

```bash
composer require ogmdev/infinite-listing-bundle
```

## Usage

A listing is a service described by attributes, served by one controller action for the page and
for every batch:

```php
#[AsInfiniteListing('agencies', defaultSort: 'name')]
#[SortKey('name', 'a.name')]
#[SortKey('city', ['a.city', 'a.name'])]
final readonly class AgencyListing implements ListingSource
{
    public function __construct(private AgencyRepository $agencies) {}

    public function queryBuilder(?object $criteria): QueryBuilder
    {
        return $this->agencies->filtered($criteria);
    }
}
```

```php
#[Route('/agencies', name: 'agencies')]
public function index(#[MapListing(AgencyListing::class)] ListingRequest $listing, ListingResponder $responder): Response
{
    return $responder->respond($listing, null, 'agencies/index.html.twig', 'agencies/_listing.html.twig');
}
```

[The documentation](docs/index.md) covers the configuration, the templates, the Stimulus controller,
the total, authentication, Sylius grids and how the keyset places `NULL`s.

## Development

```bash
composer update
php tests/Application/bin/console importmap:install
vendor/bin/phpunit                       # SQLite; set DATABASE_URL for MySQL, MariaDB or PostgreSQL
composer phpstan && composer cs && composer rector
php tests/Application/bin/console lint:twig templates tests/Application/templates --env=test
php tests/Application/bin/console lint:xliff translations --env=test
php tests/Application/bin/console lint:container --env=test
node --test tests/js/*.test.js
```

End to end, against the demo application:

```bash
php tests/Application/bin/console demo:fixtures
php -S 127.0.0.1:8765 -t tests/Application/public tests/Application/public/index.php
cd tests/e2e && npm ci && npx playwright test
```

## License

MIT
