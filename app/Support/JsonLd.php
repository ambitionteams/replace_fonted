<?php

namespace App\Support;

/**
 * Encodes a schema.org JSON-LD object for a <script type="application/ld+json"> tag.
 * Views never write the "@context" key themselves: since Laravel 12.75 Blade compiles `@context` as a directive,
 * even inside an echo, which prints PHP source into the JSON. This helper adds it from PHP instead.
 */
class JsonLd
{
    public static function encode(array $data): string
    {
        return json_encode(['@context' => 'https://schema.org'] + $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    }
}
