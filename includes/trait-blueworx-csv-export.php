<?php
/**
 * Shared CSV-export helpers for BlueWorx reporting classes.
 *
 * @package BlueWorx_Client_WSO
 */

if (!defined('ABSPATH')) {
    exit;
}

trait BlueWorx_Csv_Export
{
    protected function protect_csv_value($value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return $value;
        }

        // Spreadsheets evaluate a cell as a formula when its first meaningful
        // character is one of = + - @, and they ignore leading whitespace (incl.
        // tab/CR) when deciding. A leading tab/CR is itself a known injection
        // vector, so neutralise both cases with a leading apostrophe.
        $leading = $value[0];
        $first_meaningful = ltrim($value, " \t\r\n");
        $first_meaningful = $first_meaningful !== '' ? $first_meaningful[0] : '';

        if (
            in_array($leading, ["\t", "\r"], true)
            || in_array($first_meaningful, ['=', '+', '-', '@'], true)
        ) {
            return "'" . $value;
        }

        return $value;
    }

    protected function send_csv_download_headers(string $filename): void
    {
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex');

        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(0); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_time_limit, Squiz.PHP.DiscouragedFunctions.Discouraged
        }
    }

    protected function write_csv_bom($output): void
    {
        // UTF-8 BOM so Excel opens the export with correct encoding.
        fwrite($output, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }
}
