# Design

## Context

See proposal.md (Why) and the delta spec for the requirement. The parts of the current code that shape the approach:

- `TrafficReportQuery::funnel()` builds one row per source and medium from `visitsBySource()`, `cartsBySource()` and `ordersBySource()`. It adds the unknown row (orders without a source) last, then computes each row's `order_rate`. `ordersBySource()` already returns only the orders that count, with each split order counted once, as `CountedOrders::placedQuery()` defines.
- `TrafficReportQuery::totals()` sums `funnel()`. Its `orders` value is the sum of the orders of every row, including the unknown row. It is the figure the "Orders" stat shows.
- `TrafficSourceFunnelTable` is a Filament `TableWidget` over the array records `funnel()` returns. It formats rates with `InteractsWithTrafficReport::formatOrderRate()`, which shows a value from 0 to 1 as a percentage with one decimal ("10.0%"), or null. It also formats the order rate and cart order rate stats.
- The only consumers of `funnel()` rows are `totals()`, the table widget and tests. lunar-frontend does not read them.

## Goals / Non-Goals

**Goals:**

- The share uses exactly the orders the "Orders" stat counts, so the column and the stat cannot disagree.
- No extra query.

**Non-Goals:**

- Making the shown shares add up to exactly 100.00%. Each share is rounded on its own.
- Changing any existing column, stat or rate.

## Decisions

### Compute the share in `funnel()`

`funnel()` gets a new `order_share` key on every row, including the unknown row. After the rows are built, the total is the sum of `orders` over all rows, the same sum `totals()['orders']` returns. Each row's `order_share` is its `orders` divided by that total. The reuse of `rate()` makes it null when the total is 0.

- Alternative: compute it in the widget from `totals()`. That puts report logic in the UI and leaves the query's rows incomplete for tests and any later consumer. Rejected.
- Alternative: run a separate count query for the total. That adds a query and a second definition of "orders that count". Rejected.

### Place the column second to last

The column order becomes: Source, Medium, Visits, Carts, Orders, Order value, **Order share**, Order rate (user decision). The two percentage columns sit side by side at the end. Their labels (see Wording) and their decimals (two for the share, one for the order rate) tell them apart.

### Show the share with two decimals

The column shows the share with two decimals ("33.33%") (user decision), with the placeholder "—" when there is no share, like the order rate column. `formatOrderRate()` gets an optional `int $decimals = 1` parameter, and the share column passes 2. The order rate column and the stats call it as before, so they keep one decimal.

- Alternative: a separate `formatOrderShare()` helper. It repeats the formatting for one argument. Rejected.
- Alternative: two decimals for every rate. The user chose two decimals for the share only, so the order rate column and the stats keep one. Rejected.

### Wording that cannot be confused with the order rate

| Locale | Order rate (existing) | Share of orders (new) |
| --- | --- | --- |
| en | Order rate | Order share |
| hu | Rendelési arány | Rendelési részarány |
| ro | Rată de comandă | Pondere comenzi |

In Hungarian, "Rendelési arány" is already the order rate's label, and "Rendelések aránya" would read almost like it. The label uses "részarány" (a part's proportion of the whole) instead (user decision): it keeps "arány" but names a part of the total. The English and Romanian labels are shortened to match.

## Risks / Trade-offs

- [A shop with many orders without a source, such as orders created in the admin or placed before recording was switched on, gets a large Unknown share, and the source shares look smaller] → The unknown row shows its own share, so the gap is visible instead of hidden. The shares stay true to the "Orders" stat.
- [Shares rounded to two decimals can add up to 99.99% or 100.01%] → Accepted. The spec allows rounding, and an adjustment such as largest remainder would make a row's share differ from its own orders divided by the total.
- [The share and the order rate are now adjacent percentage columns, so staff could read one for the other] → Different labels and different decimals.
- [Adding a key changes the shape of `funnel()` rows] → Its only consumers are in this package. The one test that compares a whole row with `toBe()` gets the new key.

## Migration Plan

No data or schema change. Deploy as usual, and the column shows for every period, including past ones. Rollback is a revert.
