<?php

use Lunar\Admin\Support\AiAssistant\InvalidToolRequest;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;
use Lunar\Models\Language;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Language::factory()->create(['code' => 'hu', 'name' => 'Magyar', 'default' => true]);
    Language::factory()->create(['code' => 'ro', 'name' => 'Română', 'default' => false]);
});

it('reads one text per shop language in the shop language order', function () {
    $texts = app(TranslatedTexts::class)->parse('text', ['RO = Salut ', 'hu=Szia=hello'], required: true);

    expect($texts)->toBe(['hu' => 'Szia=hello', 'ro' => 'Salut']);
});

it('reads an optional text that is not given as none', function () {
    expect(app(TranslatedTexts::class)->parse('link_label', [], required: false))->toBe([]);
});

it('reports a text the assistant must fix', function (array $entries, bool $required, ?int $maxLength, string $problem) {
    try {
        app(TranslatedTexts::class)->parse('text', $entries, $required, $maxLength);
    } catch (InvalidToolRequest $invalid) {
        expect($invalid->problems)->toContain($problem);

        return;
    }

    $this->fail('The text was accepted.');
})->with([
    'not given' => [[], true, null, 'text is missing: write it from what the user asked for, in every shop language (hu (default), ro), or ask the user what it should say.'],
    'unknown language' => [['hu=Szia', 'ro=Salut', 'de=Hallo'], true, null, 'text: "de" is not a shop language. Shop languages: hu (default), ro.'],
    'no language code' => [['Szia', 'ro=Salut'], true, null, 'text: "Szia" must be code=text, where code is a shop language: hu (default), ro.'],
    'language given twice' => [['hu=Szia', 'HU=Hello', 'ro=Salut'], true, null, 'text gives the hu text more than once.'],
    'missing translation' => [['hu=Szia'], true, null, 'text has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.'],
    'missing translation of an optional text' => [['ro=Salut'], false, null, 'text has no text in: hu. Translate it into these languages yourself and call the tool again; do not ask the user.'],
    'missing default language' => [['ro=Salut'], true, null, 'text has no text in: hu. Translate it into these languages yourself and call the tool again; do not ask the user.'],
    'too long' => [['hu='.str_repeat('a', 11), 'ro=b'], true, 10, 'text in hu must be at most 10 characters.'],
]);

it('reports every problem of the text at once', function () {
    try {
        app(TranslatedTexts::class)->parse('text', ['de=Hallo', 'ro='.str_repeat('a', 11)], required: true, maxLength: 10);
    } catch (InvalidToolRequest $invalid) {
        expect($invalid->problems)->toBe([
            'text: "de" is not a shop language. Shop languages: hu (default), ro.',
            'text in ro must be at most 10 characters.',
            'text has no text in: hu. Translate it into these languages yourself and call the tool again; do not ask the user.',
        ]);

        return;
    }

    $this->fail('The text was accepted.');
});

it('turns announcement text into one paragraph per line with bold and italic, escaping HTML', function () {
    $html = app(TranslatedTexts::class)->inlineHtml(['hu' => "**Ingyenes** szállítás <script>alert(1)</script>\n\n*300 lej* felett"]);

    expect($html)->toBe(['hu' => '<p><strong>Ingyenes</strong> szállítás &lt;script&gt;alert(1)&lt;/script&gt;</p><p><em>300 lej</em> felett</p>']);
});

it('turns a popup body into HTML, escaping HTML and dropping unsafe links', function () {
    $html = app(TranslatedTexts::class)->html(['ro' => "Salut <b>tuturor</b>\n\n- [magazin](https://magazin.test)\n- [click](javascript:alert(1))"]);

    expect($html)->toBe(['ro' => "<p>Salut &lt;b&gt;tuturor&lt;/b&gt;</p>\n<ul>\n<li><a href=\"https://magazin.test\">magazin</a></li>\n<li><a>click</a></li>\n</ul>"]);
});
