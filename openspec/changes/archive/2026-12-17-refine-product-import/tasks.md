# Tasks

Work on a `feature/LFP-971` branch. Run tests with `php -d memory_limit=-1 vendor/bin/pest <path>`. The product-import suite is `--testsuite product-import`. Run `vendor/bin/pint --dirty --format agent` after PHP changes.

## 1. Products join the ancestors of their collections

- [x] 1.1 Add the `collectionAncestors` map (collection id → ancestor ids) to `packages/product-import/src/Persisting/CommitContext.php`.
  - In `for()`, build it from the non-skipped category decisions that have a target and from the additional collections that still exist, with one `Collection::query()->whereIn('id', …)->with('ancestors')` load.
  - In `ProductUpserter::writeProduct()`, add the ancestors of every collection in the merged list of categories and additional collections before `syncWithoutDetaching()`.

  Verify with new cases in `tests/product-import/Feature/Persisting/ProductUpserterTest.php`:
  - an existing path `Femei > Tricouri` puts a new product in both;
  - a decision to create `Vară` under the existing `Femei > Rochii` puts the product in all three;
  - a category set to an existing child collection adds its parent;
  - an additional collection `Téli akció` under `Akciók` also adds `Akciók`;
  - an updated product in `Noutăți` ends in `Noutăți`, `Femei` and `Tricouri`.

  Update the existing expectations that list `Tricouri` without `Femei` to include `Femei`. These are the case around the current line 104 and the cases "a product is added to every category of its list", "variation rows without categories take the categories of the group", "an additional collection deleted before the import is ignored" and "an existing collection is kept when a category is added". Run `ProductUpserterTest`, `Feature/Jobs/CommitImportTest.php` and `Feature/Persisting/TaxonomyCreatorTest.php` and verify they pass.
- [x] 1.2 Update the product-import row of `docs/system/CODE_MAP.md`: products join the ancestors of their categories and additional collections. Add a changelog bullet. Use the branch's day file under `docs/changelog/` if the branch already has one, otherwise the implementation day's file. Verify the row names only behavior that exists after 1.1.

## 2. Integration checks

- [x] 2.1 Run `php -d memory_limit=-1 vendor/bin/pest --testsuite product-import`, `vendor/bin/pint --test` on the changed paths, and `vendor/bin/phpstan analyse --memory-limit=-1 --no-progress` limited to the package. Verify the tests pass and no new pint or PHPStan finding appears compared to main.
- [x] 2.2 End-to-end on `webshop-demo.test`, after a lerd `db snapshot` and with the user logged in to the admin: import a file with `A > B` categories and an additional collection that has a parent. Verify that the products are in both category collections, in the additional collection, and in its parent. Drive the queue with `queue:work --queue=default --stop-when-empty`.

## Workflow follow-up

- Archive the change with `/opsx:archive` after review, then verify that `openspec/specs/catalog/product-import-commit/spec.md` contains the merged requirements.
