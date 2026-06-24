<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Guarded ACF user-field reader shared across BlueWorx Labs modules. Reads
 * via ACF when available, falls back to user meta, and always returns a
 * sanitised scalar string.
 */
trait BlueWorx_Acf_Reader
{
    protected function acf_user_value(int $user_id, string $field_name): string
    {
        $value = null;

        if (function_exists('get_field')) {
            try {
                $value = get_field($field_name, 'user_' . $user_id);
            } catch (Throwable $exception) {
                $value = null;
            }
        }

        if ($value === null) {
            $value = get_user_meta($user_id, $field_name, true);
        }

        return $this->format_acf_value($value);
    }

    protected function format_acf_value($value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if ($value === null || $value === '') {
            return '';
        }

        if (is_scalar($value)) {
            return sanitize_text_field((string) $value);
        }

        $json = wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json ? $json : '';
    }
}
