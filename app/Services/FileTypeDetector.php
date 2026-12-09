<?php

namespace App\Services;

use App\Enums\FileType;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Detects the type of an upload from its content, never from its name.
 *
 * DOCX packages are inspected directly: libmagic guesses them from the order of
 * the zip entries, so it misses valid documents and accepts unrelated zips.
 * Uploads are hostile input, so nothing here parses XML and the zip is bounded
 * before libzip reads it.
 */
class FileTypeDetector
{
    private const BLOCKED_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar'];

    private const ZIP_SIGNATURE = "PK\x03\x04";

    private const ZIP_DIRECTORY_SIGNATURE = "PK\x01\x02";

    /**
     * Real documents have tens of entries, rarely hundreds. libzip takes quadratic time
     * to open an archive whose entry names have colliding hashes.
     */
    private const MAX_ZIP_ENTRIES = 4096;

    private const DOCX_MAIN_PART = 'word/document.xml';

    private const DOCX_MAIN_CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

    /** Real ones are a few KB. The limit protects against zip bombs. */
    private const MAX_CONTENT_TYPES_BYTES = 64 * 1024;

    /**
     * Null if the upload is not an accepted type.
     */
    public function detect(UploadedFile $upload): ?FileType
    {
        // As Laravel's `mimes` rule does, refuse PHP file names whatever the content is.
        if (in_array(strtolower(trim($upload->getClientOriginalExtension())), self::BLOCKED_EXTENSIONS, true)) {
            return null;
        }

        if ($upload->guessExtension() === FileType::Pdf->value) {
            return FileType::Pdf;
        }

        return $this->isDocx($upload->getPathname()) ? FileType::Docx : null;
    }

    private function isDocx(string $path): bool
    {
        if (file_get_contents($path, length: strlen(self::ZIP_SIGNATURE)) !== self::ZIP_SIGNATURE) {
            return false;
        }

        if ($this->hasTooManyEntries($path)) {
            return false;
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            if ($zip->locateName(self::DOCX_MAIN_PART) === false) {
                return false;
            }

            // Read one byte past the limit to notice a larger entry without inflating all of it.
            // The size in the zip headers is not trusted. A damaged entry is just "not a DOCX".
            $contentTypes = @$zip->getFromName('[Content_Types].xml', self::MAX_CONTENT_TYPES_BYTES + 1);

            return is_string($contentTypes)
                && strlen($contentTypes) <= self::MAX_CONTENT_TYPES_BYTES
                && str_contains($contentTypes, self::DOCX_MAIN_CONTENT_TYPE);
        } finally {
            $zip->close();
        }
    }

    /**
     * Counts the central directory headers actually present in the file, because the
     * entry count declared at the end of a zip can be forged.
     */
    private function hasTooManyEntries(string $path): bool
    {
        $stream = fopen($path, 'rb');

        if ($stream === false) {
            return true;
        }

        try {
            $count = 0;
            $tail = '';

            while ($count <= self::MAX_ZIP_ENTRIES && ($read = fread($stream, 65536)) !== false && $read !== '') {
                // Keep the last 3 bytes to find a signature split between two reads.
                $chunk = $tail.$read;
                $count += substr_count($chunk, self::ZIP_DIRECTORY_SIGNATURE);
                $tail = substr($chunk, -(strlen(self::ZIP_DIRECTORY_SIGNATURE) - 1));
            }

            return $count > self::MAX_ZIP_ENTRIES;
        } finally {
            fclose($stream);
        }
    }
}
