<?php

namespace App\Rss;

use DOMDocument;
use UnexpectedValueException;

final class SecureXml
{
    public static function parse(#[\SensitiveParameter] string $data): DOMDocument
    {
        $data = trim($data, " \t\r\n");
        // Some libxml versions report the BOM's encoding instead of the declared one.
        if (str_starts_with($data, "\xef\xbb\xbf")) {
            $data = substr($data, 3);
        }
        if (str_contains($data, "\0") || str_starts_with($data, "\x4c\x6f\xa7\x94")
            || str_starts_with($data, "\xef\xbb\xbf")) {
            throw new UnexpectedValueException('Unsafe XML declaration or encoding.');
        }
        if ($data === '') {
            throw new UnexpectedValueException('Invalid feed XML.');
        }

        $document = new DOMDocument();
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $document->validateOnParse = false;
        $options = LIBXML_NONET | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0);

        // NONET alone does not cover local files. Scope the deny-all loader to this parse.
        $previousLoader = libxml_get_external_entity_loader();
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            libxml_set_external_entity_loader(static fn () => null);
            if (!$document->loadXML($data, $options)) {
                throw new UnexpectedValueException('Invalid feed XML.');
            }

            $encoding = strtolower($document->encoding ?? 'utf-8');
            if ($document->doctype !== null
                || !in_array($encoding, ['utf-8', 'utf8', 'us-ascii', 'iso-8859-1', 'windows-1252'], true)) {
                throw new UnexpectedValueException('Unsafe XML declaration or encoding.');
            }

            return $document;
        } finally {
            libxml_set_external_entity_loader($previousLoader);
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }
}
