<?php

namespace Lunar\Admin\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Validates a product video upload against the shop's video settings (`lunar.media.videos`).
 */
class SecureVideoUploadRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isSecureVideo($value)) {
            return;
        }

        $fail('validation.mimes')->translate([
            'values' => implode(', ', config('lunar.media.videos.allowed_file_extensions', [])),
        ]);
    }

    /**
     * Whether the value is an uploaded video with an allowed content type, an allowed
     * extension and a file name without a dangerous double extension or a null byte.
     */
    protected function isSecureVideo(mixed $value): bool
    {
        if (! $value instanceof UploadedFile) {
            return false;
        }

        if (! in_array($value->getMimeType(), config('lunar.media.videos.accepted_file_types', []), true)) {
            return false;
        }

        if (! in_array(Str::lower($value->getClientOriginalExtension()), config('lunar.media.videos.allowed_file_extensions', []), true)) {
            return false;
        }

        $fileName = Str::lower($value->getClientOriginalName());

        if (Str::contains($fileName, "\0")) {
            return false;
        }

        return ! collect(config('lunar.media.dangerous_file_extensions', []))
            ->contains(fn (string $extension): bool => Str::contains($fileName, '.'.Str::lower($extension).'.'));
    }
}
