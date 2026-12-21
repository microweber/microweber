<?php

namespace MicroweberPackages\Tag;

/**
 * Tag names are plain text. HTML in a tag name (for example
 * <img src=x onerror=...>) would run as script wherever a template prints the
 * tag without escaping, so it is removed when tags are saved.
 */
class TagName
{
    public static function clean($name): string
    {
        if (!is_scalar($name)) {
            return '';
        }

        $name = (string)$name;
        // Decode first, so encoded markup like &lt;script&gt; is removed too
        $name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = strip_tags($name);
        $name = str_replace(['<', '>', '"', '`'], '', $name);

        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    public static function cleanList($names): array
    {
        if (!is_array($names)) {
            return [];
        }

        return array_values(array_filter(array_map([self::class, 'clean'], $names), 'strlen'));
    }
}
