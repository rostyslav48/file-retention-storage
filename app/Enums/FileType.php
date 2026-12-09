<?php

namespace App\Enums;

/**
 * The accepted upload types. The value is the stored extension.
 */
enum FileType: string
{
    case Pdf = 'pdf';
    case Docx = 'docx';

    public function mimeType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Docx => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        };
    }
}
