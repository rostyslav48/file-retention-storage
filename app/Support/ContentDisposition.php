<?php

namespace App\Support;

use App\Models\StoredFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * `Content-Disposition` (RFC 6266) for a stored file under its original name.
 * The object is named by UUID, so the original name only exists in this header.
 */
final class ContentDisposition
{
    public static function attachment(StoredFile $file): string
    {
        return self::make(HeaderUtils::DISPOSITION_ATTACHMENT, $file);
    }

    public static function inline(StoredFile $file): string
    {
        return self::make(HeaderUtils::DISPOSITION_INLINE, $file);
    }

    private static function make(string $disposition, StoredFile $file): string
    {
        $name = str_replace(['/', '\\'], '_', $file->original_name);

        // Plain-ASCII variant for clients that ignore the UTF-8 `filename*` parameter.
        $fallback = (string) preg_replace('/[^\x20-\x7E]|%/', '_', Str::ascii($name));

        // A name with nothing transliterable (e.g. CJK only) would leave just ".pdf" or nothing.
        if (trim(pathinfo($fallback, PATHINFO_FILENAME)) === '') {
            $fallback = "download.{$file->extension}";
        }

        return HeaderUtils::makeDisposition($disposition, $name, $fallback);
    }
}
