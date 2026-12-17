# Design

## Context

The product import (`packages/product-import`) writes an approved import with one queued chain, built by `Persisting/CommitChain`. `CommitTaxonomy` first creates the decided categories, brands, options, and discounts in one transaction. A batch of `CommitProductGroups` jobs then writes the products (25 groups per job, one transaction per group).

Category values are collected and decided per full path (`ValueKeys::category`). A value's `target_id` is the leaf collection. It is either matched, picked by staff, or written back by `TaxonomyCreator`. `ProductUpserter::collectionIds()` returns exactly those leaf ids. `CommitContext::for()` keeps the chosen additional collections that still exist, and `ProductUpserter::writeProduct()` merges them with the category ids before `syncWithoutDetaching()`. `Lunar\Models\Collection` is a nested set scoped by `collection_group_id`, with soft deletes.

## Goals / Non-Goals

**Goals:**

- A product that the import adds to a category or to an additional collection is also in every ancestor of that collection, both when the import creates it and when it updates it.
- One ancestor load per job, not one per product.
- No migration, and no change to the review step or its counts.

**Non-Goals:**

- Adding products to parent categories outside an import.
- Storefront listings that include the products of descendant collections.

## Decisions

### Ancestors resolved once per job in `CommitContext`

`CommitContext::for()` collects the category decisions that have a target and are not skipped, and the additional collections that still exist. It loads them with one `Collection::query()->whereIn('id', …)->with('ancestors')`. The nested set's eager load matches by scope, and soft-deleted ancestors are excluded. The result is a new `collectionAncestors` map: collection id → list of ancestor ids.

`ProductUpserter::writeProduct()` adds the ancestors of every collection in its merged list: the category targets and the additional collections. The context is built per `CommitProductGroups` job, after `CommitTaxonomy` has written the ids of created categories, so created levels and their ancestors are known. `syncWithoutDetaching()` without pivot data keeps the position of existing memberships, as now.

*Alternatives:*

- Collecting each path prefix as its own review value. This changes the review counts and UI, and it does not cover a category that staff point at a deep existing collection.
- An ancestor query per product. These are N queries for the same few collections.
- Leaving the additional collections unexpanded, because staff pick them by hand. The user chose to expand them like categories, so a chosen child collection also lists the products in its parent.
- A storefront that shows descendant products. That is outside this repository, and the admin collection pages would still list only direct products.

## Risks / Trade-offs

- [Parent memberships are not wanted for some trees, e.g. a seasonal collection chosen as an additional collection under a parent that should not list the products] → Accepted (user decision): additional collections follow the same rule as categories. Parent membership is not configurable (YAGNI). An import option can be added later without changing the default.
- [Re-importing a file adds parents to products imported before] → Intended: the same rule now holds for every import.

## Migration Plan

No migration and no config change. Deploy normally. A queue worker restart (`queue:restart`, part of the deploy) loads the new job code.
