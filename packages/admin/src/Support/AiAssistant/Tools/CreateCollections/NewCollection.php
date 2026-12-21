<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateCollections;

/**
 * One collection a create_collections request creates.
 */
final readonly class NewCollection
{
    /**
     * @param  string  $number  Its place in the requested tree, e.g. "1.2".
     * @param  string|null  $parentNumber  The number of the new collection it goes under; null for a top-level one.
     * @param  array<string, string>  $names  Language code => name, in the shop's language order.
     * @param  array<string, array<string, string>>  $attributes  Attribute handle => language code => text as the assistant gave it (Markdown for rich text), in the edit page's order; empty for none.
     * @param  array<string, array<string, string>>  $attributeValues  Attribute handle => language code => the value to store: rich text as the admin rich text editor stores it.
     */
    public function __construct(
        public string $number,
        public ?string $parentNumber,
        public array $names,
        public array $attributes = [],
        public array $attributeValues = [],
    ) {}
}
