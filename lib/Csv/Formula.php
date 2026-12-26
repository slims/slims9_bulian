<?php
/**
 * Spreadsheet programs run a text that starts with "=", "+", "-" or "@" as a formula.
 * Exports put an apostrophe before such a text, and imports take it away again.
 */

namespace SLiMS\Csv;

class Formula
{
    /**
     * Use it for every value that is written to a CSV or tab separated file
     *
     * @param mixed $value
     * @return string
     */
    public static function escape($value): string
    {
        $value = (string)$value;
        return self::isFormula($value) ? "'" . $value : $value;
    }

    /**
     * Use it for every value that is read from an exported file
     *
     * @param mixed $value
     * @return mixed
     */
    public static function unescape($value)
    {
        return is_string($value) && $value !== '' && $value[0] === "'" && self::isFormula($value) ? substr($value, 1) : $value;
    }

    /**
     * Leading apostrophes are ignored, so a text that had one before the export gets it back.
     * Numbers and signs without any text, such as "-5" and "-", are harmless.
     */
    private static function isFormula(string $value): bool
    {
        $value = ltrim($value, "'");
        // the second part are the full width forms of the same signs
        return preg_match('/^\s*(?:[=+\-@]|\xEF\xBC[\x9D\x8B\x8D\xA0])/', $value) === 1
            && !is_numeric($value)
            && trim($value, "=+-@ \t\r\n") !== '';
    }
}
