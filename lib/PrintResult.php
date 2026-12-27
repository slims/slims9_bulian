<?php
/**
 * Print results (member cards, labels, barcodes, reports) of the admin area.
 *
 * The generated page is kept in the admin session and served by
 * admin/print_result.php, so it can only be opened by the staff member who
 * created it. It is never written to the public files/ directory.
 */

namespace SLiMS;

class PrintResult
{
    private const SESSION_KEY = 'print_result';

    /**
     * Keep a generated page and return the URL that shows it.
     * Only the latest result is kept, to keep the session small.
     */
    public static function store(string $html): string
    {
        self::removeLegacyFiles();
        $id = bin2hex(random_bytes(16));
        $_SESSION[self::SESSION_KEY] = ['id' => $id, 'html' => $html];
        return SWB . 'admin/print_result.php?id=' . $id;
    }

    public static function get(string $id): ?string
    {
        $result = $_SESSION[self::SESSION_KEY] ?? null;
        return is_array($result) && hash_equals($result['id'], $id) ? $result['html'] : null;
    }

    /** older versions left these pages in the public files/ directory */
    private static function removeLegacyFiles(): void
    {
        $files = array_merge(
            glob(UPLOAD . '*_print_result_*.html') ?: [],
            glob(REPBS . '*_print_result.html') ?: []
        );
        foreach ($files as $file) {
            if (is_file($file) && is_writable(dirname($file))) unlink($file);
        }
    }
}
