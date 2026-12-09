<?php

namespace App\Http\Requests;

use App\Services\FileTypeDetector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Number;

/**
 * Upload validation: one PDF or DOCX file per request, detected by content.
 */
class StoreFileRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|Closure>>
     */
    public function rules(FileTypeDetector $detector): array
    {
        $type = function (string $attribute, mixed $value, Closure $fail) use ($detector): void {
            if (! $value instanceof UploadedFile || $detector->detect($value) === null) {
                $fail('Only PDF and DOCX files are allowed.');
            }
        };

        // The size comes first, so an oversize file is never opened.
        return [
            'file' => ['bail', 'required', 'file', 'max:'.config()->integer('files.max_size_kb'), $type],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxSize = Number::fileSize(config()->integer('files.max_size_kb') * 1024, maxPrecision: 1);

        return [
            'file.required' => 'Choose a file to upload.',
            'file.max' => "The file must not be larger than {$maxSize}.",
        ];
    }
}
