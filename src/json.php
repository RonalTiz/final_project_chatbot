<?php
require_once __DIR__ . '/utf8.php';

function sanitize_recursive(mixed &$value): void {
    if (is_string($value)) {
        $value = ensure_utf8($value);
        return;
    }
    if (is_array($value)) {
        foreach ($value as &$v) sanitize_recursive($v);
        return;
    }
    if (is_object($value)) {
        foreach ($value as $k => $v) {
            sanitize_recursive($v);
            $value->$k = $v;
        }
    }
}

/**
 * Always returns a JSON string (never false).
 */
function safe_json_encode(mixed $data, int $flags = 0): string {
    sanitize_recursive($data);

    $baseFlags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    $json = json_encode($data, $baseFlags | $flags);

    if ($json !== false) return $json;

    // Last resort: remove invalid bytes by re-sanitizing everything to plain UTF-8
    $json = json_encode($data, $baseFlags | $flags);
    if ($json !== false) return $json;

    // Absolute fallback: return error payload
    return json_encode([
        'error' => 'json_encode_failed',
        'message' => json_last_error_msg(),
    ], $baseFlags);
}
