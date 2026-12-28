# Changelog

## 0.1.0 — 2026-12-28

- Keyset cursor bound to its listing, sort and direction, signed, portable across MySQL, MariaDB,
  PostgreSQL and SQLite, with `NULL`s placed first or last on every database. Its seek condition
  opens with a range on the leading column, so an index starts the scan at the cursor, and a
  nullable leading column is read in two segments, values then `NULL`s, each in index order. On
  PostgreSQL and SQLite it is a row comparison when the sort allows it, so a batch does not read the
  rows sharing the cursor's leading value. A mapped field travels through its Doctrine type, custom
  types included.
- Fragment negotiation on the `Turbo-Frame` of the listing's pager, `422` for a foreign cursor, a
  `401` entry point decorator for the batches.
- Sorts and queries a keyset cannot read are refused by an exception: a `smallfloat` column on MySQL
  and MariaDB, a to-many collection selected without a `WITH` condition.
- A cursor issued before the columns of its sort changed gets the `422`, and the retry button then
  reloads the page.
- Settings that read environment variables.
- Turbo Streams batches, a lazy sentinel, a reload of the loaded rows through `until`.
- Total known without a `COUNT` when the list fits in one batch or its end is reached;
  `count_total: true` counts on a full page load.
- Stimulus controller: loading, failure announced as an alert, retry, reload on `401` or on a
  redirect to another page, `aria-live` announcement in every plural form of the locale, optional
  virtualization with `@tanstack/virtual-core`. A Turbo Stream aimed at a virtualized row applies in
  or out of the DOM, and the window restarts after a page refresh by morphing.
- A return through the history gives back the loaded rows and the scroll position; a virtualized
  list restarts from its first batch.
- `{name}:reload` on an empty list fetches its first rows.
- A Symfony form passed to the responder is rendered as its view, and an invalid one answers the page
  with a `422`.
- Neutral Twig templates and French and English translations.
- `ogmdev_infinite_listing/doctrine_orm` driver for sylius/grid-bundle 1.16.
