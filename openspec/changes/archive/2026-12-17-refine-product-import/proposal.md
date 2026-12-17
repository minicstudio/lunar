# Proposal

## Why

LFP-971: staff imported the garden pool products with the AI product import and found that products do not appear in their parent categories. A row whose category is `Medencék > Kerti medencék` is added only to the leaf collection (`Kerti medencék`). The listing of the main collection (`Medencék`) does not show these products.

The ticket also asked for a way to stop an import when staff notice a mistake. This meant the first steps: reading the file and the AI analysis. Staff can already cancel an import in those steps with the **Cancel import** header action, so this change adds no stop.

## What Changes

- **Parent categories (user decision).** A product that the import adds to a category or to an additional collection is also added to every ancestor of that collection in the collection tree. For example, `A > B > C` puts the product in A, B, and C.
  - This applies to products the import creates and to products it updates (user decision), the same way categories are already added without removing existing ones.
  - Ancestors come from the tree of the collection the review decided on. This includes an existing collection that staff picked by hand.
  - The additional collections of the import are expanded the same way (user decision). For example, the additional collection `Téli akció` under `Akciók` also puts the products in `Akciók`.

## Capabilities

### New Capabilities

- None.

### Modified Capabilities

- `catalog/product-import-commit`: new requirement that products join the ancestors of their collections. The "existing category kept" scenario now includes the parent category, and the additional collections requirement includes their ancestors.

## Impact

- `packages/product-import`: `Persisting/CommitContext` and `ProductUpserter` (collection ancestors).
- No migration, no new dependency, no new translation. No change to the storefront or other packages.
- Tests in `tests/product-import`. `ProductUpserterTest` expectations change where a product with `Femei > Tricouri` was expected only in `Tricouri`.
- Docs: `docs/system/CODE_MAP.md` (product-import row) and `docs/changelog/`.
- Out of scope:
  - stopping a running import (see Why);
  - adding existing products to parent categories outside an import;
  - storefront collection listings that include descendant collections.
