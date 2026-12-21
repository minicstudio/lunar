# Spec Delta

## ADDED Requirements

### Requirement: Share of orders by source
In the carts and orders by source table, each source and medium, and the unknown row, SHALL show its share of orders: its orders divided by all orders that count in the period. These are the orders the period's order total counts, so the shares of all rows SHALL add up to 100%, allowing for rounding. When the period has no orders that count, no row SHALL show a share. The share SHALL be shown as a percentage with two decimals.

#### Scenario: Shares of every source
- **WHEN** the period holds 84 placed `google` / `organic` orders, 46 `google` / `cpc` orders, 30 `facebook` / `social` orders, 20 `direct` / `none` orders and 20 orders without a source, all of which count
- **THEN** the table shows a share of orders of 42% for Google · Organic search, 23% for Google · Paid ad, 15% for Facebook · Social, 10% for Direct and 10% for Unknown

#### Scenario: Each medium of a source has its own share
- **WHEN** the period holds 3 `google` / `organic` orders and 1 `google` / `cpc` order, and no other orders
- **THEN** the Google · Organic search row shows 75% and the Google · Paid ad row shows 25%, and the table shows no combined share for Google

#### Scenario: Source with visits but no orders
- **WHEN** the period holds 50 `facebook` / `social` visits and no Facebook orders, and 4 `google` / `organic` orders
- **THEN** the Facebook row shows a share of orders of 0%, and the Google row shows 100%

#### Scenario: Orders that do not count are left out
- **WHEN** the period holds 4 placed `facebook` / `social` orders, one of which is moved to `test-order`, and 1 placed order without a source
- **THEN** the Facebook row shows a share of orders of 75% and the unknown row shows 25%

#### Scenario: Split order counts once
- **WHEN** the period holds a placed `facebook` / `social` order split into two orders whose status counts, and 1 placed `google` / `organic` order
- **THEN** the Facebook row and the Google row each show a share of orders of 50%

#### Scenario: Share shown with two decimals
- **WHEN** the period holds 2 `google` / `organic` orders and 1 `facebook` / `social` order, and no other orders
- **THEN** the Google · Organic search row shows a share of orders of 66.67% and the Facebook · Social row shows 33.33%

#### Scenario: Period without orders
- **WHEN** the period holds visits and carts but no orders that count
- **THEN** no row shows a share of orders
