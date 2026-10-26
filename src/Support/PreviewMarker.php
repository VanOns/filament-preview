<?php

namespace VanOns\FilamentPreview\Support;

/**
 * Encodes a field id as invisible characters appended to a value, so the
 * front-end preview can tell which form field rendered a piece of text. Entry
 * markers do the same for the titles of other records. Must stay in sync with
 * resources/js/markers.js.
 */
class PreviewMarker
{
    public const START = "\u{2062}";

    public const END = "\u{2063}";

    public const ENTRY_START = "\u{2064}";

    /**
     * One invisible character per base-4 digit.
     */
    public const DIGITS = ["\u{200C}", "\u{200D}", "\u{2060}", "\u{FEFF}"];

    /**
     * A short id that stays the same for a state path, so text the front-end
     * has already processed still points at the right field after a reorder.
     */
    public static function id(string $statePath): string
    {
        return hash('crc32b', $statePath);
    }

    public static function encode(string $id, string $start = self::START): string
    {
        $marker = '';

        foreach (str_split($id) as $hexDigit) {
            $value = (int) hexdec($hexDigit);
            $marker .= self::DIGITS[intdiv($value, 4)] . self::DIGITS[$value % 4];
        }

        return $start . $marker . self::END;
    }

    public static function encodeEntry(string $id): string
    {
        return static::encode($id, self::ENTRY_START);
    }

    /**
     * Removes all markers from a value, also one cut off by a length limit.
     */
    public static function strip(string $value): string
    {
        return preg_replace('/[' . self::START . self::ENTRY_START . '][' . implode('', self::DIGITS) . ']*' . self::END . '?/u', '', $value) ?? $value;
    }
}
