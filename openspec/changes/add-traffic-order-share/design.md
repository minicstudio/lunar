# Design

## Context

See proposal.md (Why) and the delta spec for the requirement. The parts of the current code that shape the approach:

- `TrafficReportQuery::funnel()` builds one row per source and medium from `visitsBySource()`, `cartsBySource()` and `ordersBySource()`. It adds the unknown row (orders without a source) last, then computes each row's `order_rate`. `ordersBySource()` already returns only the orders that count, with each split order counted once, as `CountedOrders::placedQuery()` defines.
- `TrafficReportQuery::totals()` sums `funnel()`. Its `orders` value is the sum of the orders of every row, including the unknown row. It is the figure the "Orders" stat shows.
- `TrafficSourceFunnelTable` is a Filament `TableWidget` over the array records `funnel()` returns. It formats rates with `InteractsWithTrafficReport::formatOrderRate()`, which shows a value from 0 to 1 as a percentage with one decimal ("10.0%"), or null.
- The only consumers of `funnel()` rows are `totals()`, the table widget and tests. lunar-frontend does not read them.

## Goals / Non-Goals

**Goals:**

- The share uses exactly the orders the "Orders" stat counts, so the column and the stat cannot disagree.
- No extra query.

**Non-Goals:**

- Making the shown shares add up to exactly 100.0%. Each share is rounded on its own.
- Changing any existing column, stat or rate.

## Decisions

### Compute the share in `funnel()`

`funnel()` gets a new `order_share` key on every row, including the unknown row. After the rows are built, the total is the sum of `orders` over all rows, the same sum `totals()['orders']` returns. Each row's `order_share` is its `orders` divided by that total. The reuse of `rate()` makes it null when the total is 0.

- Alternative: compute it in the widget from `totals()`. That puts report logic in the UI and leaves the query's rows incomplete for tests and any later consumer. Rejected.
- Alternative: run a separate count query for the total. That adds a query and a second definition of "orders that count". Rejected.

### Place the column after "Orders"

The column order becomes: Source, Medium, Visits, Carts, Orders, **Share of orders**, Order value, Order rate. The share sits next to the counts it is computed from. The order rate (orders per visit) stays last, apart from it, so staff do not mistake one rate for the other.

### Reuse the existing percentage format

The column formats with `formatOrderRate()` (one decimal, "42.0%"), with the placeholder "—" when there is no share, like the order rate column. No new helper and no rename: the helper already formats any value from 0 to 1.

### Wording that cannot be confused with the order rate

| Locale | Order rate (existing) | Share of orders (new) |
| --- | --- | --- |
| en | Order rate | Share of orders |
| hu | Rendelési arány | Részesedés a rendelésekből |
| ro | Rată de comandă | Pondere în comenzi |

In Hungarian, "Rendelések aránya" would read almost like the existing "Rendelési arány", so the label uses "részesedés" (share) instead.

## Risks / Trade-offs

- [A shop with many orders without a source, such as orders created in the admin or placed before recording was switched on, gets a large Unknown share, and the source shares look smaller] → The unknown row shows its own share, so the gap is visible instead of hidden. The shares stay true to the "Orders" stat.
- [Shares rounded to one decimal can add up to 99.9% or 100.1%] → Accepted. The spec allows rounding, and an adjustment such as largest remainder would make a row's share differ from its own orders divided by the total.
- [Adding a key changes the shape of `funnel()` rows] → Its only consumers are in this package. The one test that compares a whole row with `toBe()` gets the new key.

## Migration Plan

No data or schema change. Deploy as usual, and the column shows for every period, including past ones. Rollback is a revert.
