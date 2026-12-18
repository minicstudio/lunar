<?php

use Illuminate\Support\Carbon;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraftFactory;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\InvalidCollectionRequest;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();

    Carbon::setTestNow('2026-12-18 10:00:00');

    $this->gifts = ['names' => ['1:hu=Ajándékok', '1:ro=Cadouri']];
});

/**
 * The draft the factory builds for the arguments.
 *
 * @param  array<string, mixed>  $params
 */
function periodTestDraft(array $params): CollectionDraft
{
    return app(CollectionDraftFactory::class)->make($params);
}

/**
 * The problems the factory reports for the arguments; fails the test when there are none.
 *
 * @param  array<string, mixed>  $params
 * @return array<int, string>
 */
function periodTestProblems(array $params): array
{
    try {
        app(CollectionDraftFactory::class)->make($params);
    } catch (InvalidCollectionRequest $invalid) {
        return $invalid->problems;
    }

    test()->fail('The request was accepted.');
}

it('makes the collections available from when they are created, with no end, when no date is given', function () {
    $draft = periodTestDraft($this->gifts);

    expect($draft->startsAt)->toBeNull()
        ->and($draft->endsAt)->toBeNull()
        ->and($draft->isDefault('starts_at'))->toBeTrue()
        ->and($draft->isDefault('ends_at'))->toBeTrue();
});

it('starts a date alone at the beginning of the day and ends it at the end of the day, in the app timezone', function () {
    config(['app.timezone' => 'Europe/Bucharest']);

    $draft = periodTestDraft([...$this->gifts, 'starts_at' => '2026-12-19', 'ends_at' => '2026-12-25']);

    expect($draft->startsAt->format('Y-m-d H:i:s e'))->toBe('2026-12-19 00:00:00 Europe/Bucharest')
        ->and($draft->endsAt->format('Y-m-d H:i:s e'))->toBe('2026-12-25 23:59:59 Europe/Bucharest')
        ->and($draft->isDefault('starts_at'))->toBeFalse()
        ->and($draft->isDefault('ends_at'))->toBeFalse();
});

it('keeps a date with a time, and takes a start alone or an end alone', function () {
    $both = periodTestDraft([...$this->gifts, 'starts_at' => '2026-12-19 08:30', 'ends_at' => '2026-12-24 18:00']);
    $startOnly = periodTestDraft([...$this->gifts, 'starts_at' => '2026-12-01']);
    $endOnly = periodTestDraft([...$this->gifts, 'ends_at' => '2026-12-31']);

    expect($both->startsAt->format('Y-m-d H:i:s'))->toBe('2026-12-19 08:30:00')
        ->and($both->endsAt->format('Y-m-d H:i:s'))->toBe('2026-12-24 18:00:00')
        ->and($startOnly->startsAt->format('Y-m-d H:i:s'))->toBe('2026-12-01 00:00:00')
        ->and($startOnly->endsAt)->toBeNull()
        ->and($startOnly->isDefault('ends_at'))->toBeTrue()
        ->and($endOnly->startsAt)->toBeNull()
        ->and($endOnly->isDefault('starts_at'))->toBeTrue()
        ->and($endOnly->endsAt->format('Y-m-d H:i:s'))->toBe('2026-12-31 23:59:59');
});

it('refuses dates it cannot use', function (array $period, array $problems) {
    expect(periodTestProblems([...$this->gifts, ...$period]))->toBe($problems);
})->with([
    'an unreadable date' => [
        ['starts_at' => '2026-12-32'],
        ['starts_at "2026-12-32" is not a date: use YYYY-MM-DD or YYYY-MM-DD HH:MM.'],
    ],
    'an end before the start' => [
        ['starts_at' => '2026-12-20', 'ends_at' => '2026-12-19'],
        ['The end (2026-12-19 23:59) must be after the start (2026-12-20 00:00).'],
    ],
    'an end in the past without a start' => [
        ['ends_at' => '2026-12-17'],
        ['The end (2026-12-17 23:59) must be after the start (now, when they are created).'],
    ],
    'an end in the past after a start in the past' => [
        ['starts_at' => '2026-12-01', 'ends_at' => '2026-12-10'],
        ['The end (2026-12-10 23:59) has already passed: ask the user for a later end.'],
    ],
    'a start for hidden collections' => [
        ['visible' => false, 'starts_at' => '2026-12-19'],
        ['starts_at cannot be given with visible false: hidden collections are in no channel, so they have no availability dates. Ask the user whether the collections should be hidden, or available from the date they gave.'],
    ],
    'a period for hidden collections' => [
        ['visible' => false, 'starts_at' => '2026-12-19', 'ends_at' => '2026-12-25'],
        ['starts_at and ends_at cannot be given with visible false: hidden collections are in no channel, so they have no availability dates. Ask the user whether the collections should be hidden, or available from the date they gave.'],
    ],
]);
