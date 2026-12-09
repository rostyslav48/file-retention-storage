<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Number;

/**
 * Upload validation: one PDF or DOCX file per request, detected by content.
 */
class StoreFileRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', 'mimes:pdf,docx', 'max:'.config()->integer('files.max_size_kb')],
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
            'file.mimes' => 'Only PDF and DOCX files are allowed.',
            'file.max' => "The file must not be larger than {$maxSize}.",
        ];
    }
}
