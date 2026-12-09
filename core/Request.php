<?php
class Request
{
    /**
     * Decode the JSON request body into an associative array.
     * - Empty body            -> []
     * - Invalid / non-object  -> 400 error
     * - Nested arrays/objects are dropped (every field this API accepts is a scalar),
     *   so they can never reach a database query.
     */
    public static function json(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') return [];

        $data = json_decode($raw, true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            Response::error('Request body must be a valid JSON object', 400);
        }

        return array_filter($data, fn($v) => is_scalar($v) || $v === null);
    }

    /** Positive-integer query parameter, or null when absent/invalid. */
    public static function intQuery(string $key): ?int
    {
        if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) return null;
        $v = filter_var($_GET[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $v === false ? null : (int) $v;
    }

    /** String query parameter, or null when absent/not a string. */
    public static function strQuery(string $key): ?string
    {
        if (!isset($_GET[$key]) || !is_string($_GET[$key])) return null;
        $v = trim($_GET[$key]);
        return $v === '' ? null : $v;
    }
}
