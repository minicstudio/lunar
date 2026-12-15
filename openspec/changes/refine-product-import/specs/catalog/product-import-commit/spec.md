# Spec Delta

## ADDED Requirements

### Requirement: Products join the ancestors of their collections

Every product that the import adds to a category or to an additional collection MUST also be added to each ancestor of that collection in the collection tree, without removing it from other collections. This MUST apply to products the import creates and to products it updates, and to a category that staff set to any existing collection.

#### Scenario: Existing path

- **WHEN** the collections "Medencék > Kerti medencék" exist and the import creates a product with the category "Medencék > Kerti medencék"
- **THEN** the product is in "Medencék" and in "Kerti medencék"

#### Scenario: Created levels

- **WHEN** the review decided to create "Vară" under the existing "Femei > Rochii" and the import creates a product with that category
- **THEN** the product is in "Femei", "Rochii", and "Vară"

#### Scenario: Existing collection chosen in the review

- **WHEN** staff set the category "Úszómedence" to the existing collection "Kerti medencék", a child of "Medencék"
- **THEN** the products with that category are in "Kerti medencék" and in "Medencék"

#### Scenario: Additional collection

- **WHEN** staff choose the additional collection "Téli akció", a child of "Akciók", and no row has a category under "Akciók"
- **THEN** the imported products are in "Téli akció" and in "Akciók"

## MODIFIED Requirements

### Requirement: Existing records change only in mapped fields

An update MUST overwrite only fields that the sheet maps and whose cell is not empty. Unmapped fields MUST stay unchanged. Categories (with their ancestors), tags, discounts, associations, and images MUST be added without removing existing ones. URLs MUST NOT be overwritten (see URL slugs). A product in the trash MUST be restored. New variants of an updated group MUST be added to the existing product.

#### Scenario: Stock-only file

- **WHEN** a sheet maps only SKU and stock, no additional collection is chosen, and a row matches an existing variant
- **THEN** only that variant's stock changes, and its price, name, and categories stay as they were

#### Scenario: Existing category kept

- **WHEN** an existing product is in "Noutăți" and the row's category is "Femei > Tricouri"
- **THEN** the product is in "Noutăți", "Femei", and "Tricouri" after the import

### Requirement: Additional collections are added to every imported product

Every product that the import creates or updates MUST also be added to the import's additional collections and to their ancestors, without removing it from other collections. A chosen collection that was deleted before the import is written MUST be ignored.

#### Scenario: All products in one collection

- **WHEN** staff choose the additional collection "Toate categoriile" and the import creates 21 products and updates 13
- **THEN** all 34 products are in "Toate categoriile" and in their own categories

#### Scenario: Collection deleted meanwhile

- **WHEN** the chosen additional collection is deleted after the preview and staff start the import
- **THEN** the products are imported without it and the import does not fail

