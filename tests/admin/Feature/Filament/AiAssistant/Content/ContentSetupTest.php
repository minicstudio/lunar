<?php

use Illuminate\Support\Facades\Schema;
use Lunar\Content\Filament\Resources\AnnouncementResource;
use Lunar\Content\Filament\Resources\PopupResource;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

it('runs with the Content tables and the Content resources in the Lunar panel', function () {
    expect(Schema::hasTable('content_blocks'))->toBeTrue()
        ->and(AnnouncementResource::getUrl('index', panel: 'lunar'))->toEndWith('/content/announcements')
        ->and(PopupResource::getUrl('index', panel: 'lunar'))->toEndWith('/content/popups');
});
