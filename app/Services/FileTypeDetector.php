<?php

namespace App\Services;

use App\Enums\FileType;
use DOMDocument;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Detects the type of an upload from its content, never from its name.
 *
 * DOCX packages are inspected directly: libmagic guesses them from the order of
 * the zip entries, so it misses valid documents and accepts unrelated zips.
 */
class FileTypeDetector
{
    private const BLOCKED_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar'];

    private const ZIP_SIGNATURE = "PK\x03\x04";

    private const DOCX_MAIN_PART = 'word/document.xml';

    private const DOCX_MAIN_CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

    /**
     * Real ones are a few KB. The limit protects against zip bombs, and bounds parse time:
     * libxml is quadratic in the number of attributes of an element.
     */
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
                && $contentTypes !== ''
                && strlen($contentTypes) <= self::MAX_CONTENT_TYPES_BYTES
                && $this->declaresWordDocument($contentTypes);
        } finally {
            $zip->close();
        }
    }

    private function declaresWordDocument(string $contentTypes): bool
    {
        $xml = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            // Entities are not substituted and nothing is fetched. A DTD is not allowed in a package.
            if (! $xml->loadXML($contentTypes, LIBXML_NONET) || $xml->doctype !== null) {
                return false;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        foreach ($xml->getElementsByTagName('*') as $element) {
            if ($element->getAttribute('ContentType') === self::DOCX_MAIN_CONTENT_TYPE) {
                return true;
            }
        }

        return false;
    }
}
