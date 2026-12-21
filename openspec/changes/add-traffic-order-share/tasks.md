# Tasks

## 1. Share of orders in the report data

- [x] 1.1 Add `order_share` to every `TrafficReportQuery::funnel()` row, as design.md ("Compute the share in `funnel()`") describes:
  - after the unknown row is added, sum `orders` over all rows, including the unknown row, and set each row's `order_share` with `rate($row['orders'], $total)`, so it is null when the period has no orders that count;
  - add `order_share: ?float` to the `funnel()` return shape and mention it in its PHPDoc and in the class docblock;
  - leave `totals()` and the other rates unchanged.

  Tests in `tests/analytics/Feature/Traffic/TrafficReportQueryTest.php`, one per scenario of the delta spec's "Share of orders by source": shares of every source with the unknown row (0.42 / 0.23 / 0.15 / 0.10 / 0.10), each medium of a source with its own share, a source with visits but no orders gives `0.0`, a test order left out, a split order counted once, and a period without orders gives `null` on every row. Add `'order_share' => 1.0` to the unknown row that `orders without a source form the unknown row…` compares with `toBe()`.

  Verify with `php -d memory_limit=-1 vendor/bin/pest tests/analytics/Feature/Traffic/TrafficReportQueryTest.php`.

## 2. Share of orders column

- [x] 2.1 Show the share in the "Carts and orders by source" table:
  - **Column.** In `packages/analytics/src/Traffic/Filament/Widgets/TrafficSourceFunnelTable.php`, add `TextColumn::make('order_share')` directly after `orders`. Like `order_rate`, it formats with `formatOrderRate()`, has the placeholder `—` and is aligned to the end. Update the class docblock.
  - **Translations.** Add `columns.order_share` to `packages/analytics/resources/lang/{en,hu,ro}/traffic.php`: "Share of orders", "Részesedés a rendelésekből", "Pondere în comenzi" (design.md, "Wording").
  - **Tests** in `tests/analytics/Feature/Traffic/TrafficSourcesPageTest.php`:
    - extend `the funnel table shows each source with its order rate and the unknown row` so the shares show in order next to the orders, including the Unknown row's share;
    - assert the column state on one row with `assertTableColumnStateSet('order_share', …, <key>)`;
    - a period with visits but no orders that count shows `—` in the column.
  - **Docs:**
    - in `UPGRADE.md` (`## ⬆️ Upcoming` → Analytics Package), add each source's share of the period's orders, Unknown included, to the "Traffic sources report" per-source list;
    - in `docs/system/PROJECT_SPECIFICATION.md`, add "share of orders" to the figures the Traffic sources report shows per source and medium;
    - add an LFP-968 entry to `docs/changelog/<implementation date>.md` that says the Traffic sources table now shows each source's share of the period's orders.

  Verify with `php -d memory_limit=-1 vendor/bin/pest tests/analytics/Feature/Traffic/TrafficSourcesPageTest.php` and by opening **Analytics → Traffic sources** in the admin: the column shows after "Orders", and the shares add up to about 100%.

## 3. Integration check

- [x] 3.1 Run `vendor/bin/pint --dirty --format agent`, then `php -d memory_limit=-1 vendor/bin/pest --testsuite analytics`, and confirm the whole analytics suite passes, including the conversions tests that compare their purchases with the traffic report's order total. Then run `openspec validate add-traffic-order-share --strict` and confirm it passes.

## Workflow follow-up

- Archive the change with `/opsx:archive` after the PR for LFP-968 is reviewed and merged. Archiving syncs "Share of orders by source" into `openspec/specs/analytics/traffic-report/spec.md`.
