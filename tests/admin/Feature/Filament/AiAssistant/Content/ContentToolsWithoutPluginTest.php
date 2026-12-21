<?php

use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Minic\LaravelAiAssistant\Support\ToolRegistry;

uses(TestCase::class);

it('offers no content tool in a panel without the Content plugin', function () {
    expect(array_keys(app(ToolRegistry::class)->writeTools()))->toBe(['create_discount', 'create_collections']);
});
