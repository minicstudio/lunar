<?php

namespace Lunar\Admin\Support\AiAssistant;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;
use Lunar\Admin\Support\Concerns\RelationManagers\SearchesCollections;
use Lunar\Models\Brand;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Contracts\Collection as CollectionContract;
use Lunar\Models\Contracts\Customer as CustomerContract;
use Lunar\Models\Contracts\Product as ProductContract;
use Lunar\Models\Contracts\ProductVariant as ProductVariantContract;
use Lunar\Models\Customer;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

use function Filament\Support\generate_search_column_expression;

final class ReferenceResolver
{
    use SearchesCollections;

    public const PRODUCT = 'product';

    public const VARIANT = 'variant';

    public const COLLECTION = 'collection';

    public const COLLECTION_GROUP = 'collection_group';

    public const BRAND = 'brand';

    public const CHANNEL = 'channel';

    public const CUSTOMER_GROUP = 'customer_group';

    public const CUSTOMER = 'customer';

    /**
     * How many candidates an ambiguous reference lists.
     */
    private const MAX_CANDIDATES = 5;

    /**
     * How many search hits are compared with the reference.
     */
    private const SEARCH_LIMIT = 50;

    /**
     * Resolves the reference to the one record of the given kind it names.
     *
     * @param  string  $kind  One of this class's kind constants.
     *
     * @throws InvalidToolRequest When the reference matches no record or several records.
     */
    public function resolve(string $kind, string $reference): Model
    {
        $reference = trim($reference);
        $candidates = $this->candidates($kind, $reference)
            ->unique(fn (Model $record): mixed => $record->getKey())
            ->sortBy(fn (Model $record): mixed => $record->getKey())
            ->values();

        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        if ($candidates->isEmpty()) {
            throw InvalidToolRequest::because("No {$this->noun($kind)} matches \"{$reference}\".");
        }

        $listed = $candidates->take(self::MAX_CANDIDATES)->map(fn (Model $record): string => $this->label($record))->implode(', ');
        $more = $candidates->count() > self::MAX_CANDIDATES ? ' and others' : '';

        throw InvalidToolRequest::because(
            "\"{$reference}\" matches several {$this->noun($kind, plural: true)}: {$listed}{$more}. Ask the user which one they mean and refer to it as id:<n>."
        );
    }

    /**
     * The record's name and ID, e.g. "Summer (id:3)", as the summary and the candidate lists show it.
     */
    public function label(Model $record): string
    {
        $name = match (true) {
            $record instanceof ProductVariantContract => $record->product?->attr('name').' - '.$record->sku,
            $record instanceof ProductContract => $record->attr('name'),
            $record instanceof CollectionContract => self::getCollectionOptionLabel($record),
            $record instanceof CustomerContract => $this->customerName($record),
            default => $record->getAttribute('name'),
        };

        return "{$name} (id:{$record->getKey()})";
    }

    /**
     * The records the reference could mean: one for a unique match, none or several otherwise.
     * A bare number also means the record with that ID, so it is ambiguous when its text matches another record.
     *
     * @return SupportCollection<int, Model>
     */
    private function candidates(string $kind, string $reference): SupportCollection
    {
        if (preg_match('/^id:\s*(\d+)$/i', $reference, $matches) === 1) {
            return $this->byKey($kind, $matches[1]);
        }

        $byText = match ($kind) {
            self::PRODUCT => $this->products($reference),
            self::VARIANT => ProductVariant::modelClass()::query()->with('product')->where('sku', $reference)->get(),
            self::COLLECTION => $this->collections($reference),
            self::COLLECTION_GROUP => $this->byHandleOrName(CollectionGroup::modelClass()::query()->get(), $reference),
            self::BRAND => $this->brands($reference),
            self::CHANNEL => $this->byHandleOrName(Channel::modelClass()::query()->get(), $reference),
            self::CUSTOMER_GROUP => $this->byHandleOrName(CustomerGroup::modelClass()::query()->get(), $reference),
            self::CUSTOMER => $this->customers($reference),
        };

        return ctype_digit($reference) ? $byText->concat($this->byKey($kind, $reference)) : $byText;
    }

    /**
     * The record of the given kind with the given ID, when there is one.
     *
     * @return SupportCollection<int, Model>
     */
    private function byKey(string $kind, string $key): SupportCollection
    {
        return collect([$this->modelClass($kind)::query()->find((int) $key)])->filter();
    }

    /**
     * Products by exact variant SKU, otherwise the admin's product search with an exact name preferred.
     *
     * @return SupportCollection<int, Model>
     */
    private function products(string $reference): SupportCollection
    {
        $bySku = ProductVariant::modelClass()::query()
            ->with('product')
            ->where('sku', $reference)
            ->get()
            ->pluck('product')
            ->filter();

        if ($bySku->isNotEmpty()) {
            return $bySku;
        }

        return $this->preferExact(
            get_search_builder(Product::modelClass(), $reference)->take(self::SEARCH_LIMIT)->get(),
            fn (ProductContract $product): bool => $this->sameText($product->attr('name'), $reference),
        );
    }

    /**
     * Collections by the admin's collection search, with an exact translated name preferred.
     *
     * @return SupportCollection<int, Model>
     */
    private function collections(string $reference): SupportCollection
    {
        $hits = self::withCollectionPathRelations(
            get_search_builder(Collection::modelClass(), $reference)->take(self::SEARCH_LIMIT)
        )->get();

        return $this->preferExact(
            $hits,
            fn (CollectionContract $collection): bool => $this->sameText($collection->attr('name'), $reference),
        );
    }

    /**
     * Brands whose name contains the reference, with an exact name preferred.
     *
     * @return SupportCollection<int, Model>
     */
    private function brands(string $reference): SupportCollection
    {
        $hits = Brand::modelClass()::query()
            ->where('name', 'like', "%{$reference}%")
            ->limit(self::SEARCH_LIMIT)
            ->get();

        return $this->preferExact($hits, fn (Model $brand): bool => $this->sameText($brand->getAttribute('name'), $reference));
    }

    /**
     * Customers by an exact user email, otherwise by the first/last/company name search of the
     * customer limitation page, with an exact full or company name preferred.
     *
     * @return SupportCollection<int, Model>
     */
    private function customers(string $reference): SupportCollection
    {
        if (str_contains($reference, '@')) {
            return Customer::modelClass()::query()
                ->whereHas('users', fn (Builder $query): Builder => $query->where('email', $reference))
                ->get();
        }

        $query = Customer::modelClass()::query();

        foreach (explode(' ', Str::squish($reference)) as $word) {
            $query->where(function (Builder $query) use ($word): void {
                foreach (['first_name', 'last_name', 'company_name'] as $index => $column) {
                    $query->{$index === 0 ? 'where' : 'orWhere'}(
                        generate_search_column_expression($query->qualifyColumn($column), true, $query->getConnection()),
                        'like',
                        "%{$word}%",
                    );
                }
            });
        }

        return $this->preferExact(
            $query->limit(self::SEARCH_LIMIT)->get(),
            fn (CustomerContract $customer): bool => $this->sameText($customer->company_name, $reference)
                || $this->sameText(trim("{$customer->first_name} {$customer->last_name}"), $reference),
        );
    }

    /**
     * Records whose handle or name equals the reference, ignoring case.
     *
     * @param  SupportCollection<int, Model>  $records
     * @return SupportCollection<int, Model>
     */
    private function byHandleOrName(SupportCollection $records, string $reference): SupportCollection
    {
        return $records->filter(
            fn (Model $record): bool => $this->sameText($record->getAttribute('handle'), $reference)
                || $this->sameText($record->getAttribute('name'), $reference)
        );
    }

    /**
     * The exact matches among the hits when there are any, otherwise every hit.
     *
     * @param  SupportCollection<int, Model>  $hits
     * @param  Closure(Model): bool  $isExact
     * @return SupportCollection<int, Model>
     */
    private function preferExact(SupportCollection $hits, Closure $isExact): SupportCollection
    {
        $exact = $hits->filter($isExact);

        return $exact->isNotEmpty() ? $exact : $hits;
    }

    /**
     * Whether two texts are equal, ignoring case and surrounding or repeated spaces.
     */
    private function sameText(?string $value, string $reference): bool
    {
        return $value !== null && Str::lower(Str::squish($value)) === Str::lower(Str::squish($reference));
    }

    /**
     * The customer's company and person name, e.g. "Acme Ltd - Jane Doe".
     */
    private function customerName(CustomerContract $customer): string
    {
        return collect([$customer->company_name, trim("{$customer->first_name} {$customer->last_name}")])
            ->filter()
            ->implode(' - ');
    }

    /**
     * The model class for a kind of reference.
     *
     * @return class-string<Model>
     */
    private function modelClass(string $kind): string
    {
        return match ($kind) {
            self::PRODUCT => Product::modelClass(),
            self::VARIANT => ProductVariant::modelClass(),
            self::COLLECTION => Collection::modelClass(),
            self::COLLECTION_GROUP => CollectionGroup::modelClass(),
            self::BRAND => Brand::modelClass(),
            self::CHANNEL => Channel::modelClass(),
            self::CUSTOMER_GROUP => CustomerGroup::modelClass(),
            self::CUSTOMER => Customer::modelClass(),
        };
    }

    /**
     * The English word for a kind of reference, for messages to the assistant.
     */
    private function noun(string $kind, bool $plural = false): string
    {
        $noun = str_replace('_', ' ', $kind);

        return $plural ? Str::plural($noun) : $noun;
    }
}
