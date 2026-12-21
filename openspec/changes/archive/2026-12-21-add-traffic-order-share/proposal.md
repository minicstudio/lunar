# Proposal

## Why

LFP-968: marketing wants to see what share of a period's orders each traffic source brings, for example how many percent come from Google. That share shows how each channel performs. Today the **Traffic sources** report's "Carts and orders by source" table shows only each row's order rate (orders per visit), which does not answer that question.

The ticket names Google. The share is shown for every source, not only Google (user decision), because the same question applies to each channel.

## What Changes

- **Order share column.** The "Carts and orders by source" table gets a new "Order share" column (hu "Rendelési részarány", ro "Pondere comenzi"). Each row, including the Unknown row, shows its orders divided by all orders that count in the period. These are the same orders the "Orders" stat counts, so the rows add up to 100% (allowing for rounding).
  - It covers the period chosen at the top of the page, like every other figure in the report (user decision).
  - It is shown per source and medium, as the table's rows are today (user decision). Google · Organic search and Google · Paid ad stay separate rows. To get Google overall, staff add up its rows.
  - Only the share of order count is shown, not the share of order value (user decision).
  - When the period has no orders, the column shows no value, as other rates with a zero divisor do.
  - It is the second-to-last column, between Order value and Order rate (user decision).
  - It shows the share as a percentage with two decimals, for example 33.33%, for precision. The order rate and the report's other rates keep one decimal (user decision).
- The order rate column and the other figures do not change.

Assumption: the user did not choose between a table column and an "Orders by source" donut, so this proposal uses the recommended table column. A donut can follow later.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `analytics/traffic-report`: the "Carts and orders by source" requirement adds each row's share of the period's orders, including for the Unknown row.

## Impact

- `packages/analytics`:
  - `src/Traffic/Reports/TrafficReportQuery`: `funnel()` rows get a new `order_share` value;
  - `src/Traffic/Filament/Widgets/TrafficSourceFunnelTable`: the new column;
  - `src/Traffic/Filament/Widgets/Concerns/InteractsWithTrafficReport`: `formatOrderRate()` gets an optional number of decimals;
  - `resources/lang/{en,hu,ro}/traffic.php`: the column label.
- Tests: `tests/analytics/Feature/Traffic/TrafficReportQueryTest.php` and `TrafficSourcesPageTest.php`. The existing test that compares the whole Unknown row with `toBe()` must include the new key.
- Docs: `UPGRADE.md` (the "Traffic sources report" entry is still under Upcoming), `docs/system/PROJECT_SPECIFICATION.md` (the report's figure list) and `docs/changelog/`.
- No migration, no new permission, no config change and no new dependency. Core, admin and lunar-frontend are not changed.
- Out of scope:
  - an "Orders by source" donut;
  - share of order value;
  - combined shares per source (for example, Google across all its mediums);
  - share of visits or carts.
