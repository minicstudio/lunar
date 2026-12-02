<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Lunar\Admin\Rules\SecureVideoUploadRule;
use Lunar\Tests\Admin\TestCase;

uses(TestCase::class)
    ->group('rules');

function videoRulePasses(mixed $value): bool
{
    return Validator::make(['video' => $value], ['video' => [new SecureVideoUploadRule]])->passes();
}

it('accepts mp4 and webm videos', function (string $fileName) {
    expect(videoRulePasses(videoUpload($fileName)))->toBeTrue();
})->with(['clip.mp4', 'clip.webm', 'Clip.MP4']);

it('rejects files that are not allowed videos', function (UploadedFile $file) {
    expect(videoRulePasses($file))->toBeFalse();
})->with([
    'text file named .mp4' => fn () => videoUpload('clip.mp4', 'not a video'),
    'jpeg' => fn () => videoUpload('photo.mp4', UploadedFile::fake()->image('photo.jpg')->get()),
    'mov extension' => fn () => videoUpload('clip.mov', file_get_contents(__DIR__.'/../../Stubs/media/video.mp4')),
    'dangerous double extension' => fn () => videoUpload('clip.php.mp4'),
    'null byte in the name' => fn () => videoUpload("clip\0.mp4"),
]);

it('rejects a value that is not an upload', function () {
    expect(videoRulePasses('clip.mp4'))->toBeFalse();
});

it('rejects a type removed from the shop config', function () {
    config()->set('lunar.media.videos.accepted_file_types', ['video/mp4']);

    expect(videoRulePasses(videoUpload('clip.mp4')))->toBeTrue()
        ->and(videoRulePasses(videoUpload('clip.webm')))->toBeFalse();
});

it('names the allowed extensions in the error', function () {
    $validator = Validator::make(['video' => videoUpload('clip.mp4', 'not a video')], ['video' => [new SecureVideoUploadRule]]);

    expect($validator->errors()->first('video'))->toContain('mp4, webm');
});
