<?php
class Response
{
    public static function json($data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok($data = null, string $msg = 'OK'): void
    {
        self::json(['success' => true, 'message' => $msg, 'data' => $data]);
    }

    public static function error(string $msg, int $code = 400, $errors = null): void
    {
        self::json(['success' => false, 'message' => $msg, 'errors' => $errors], $code);
    }

    /**
     * Translate a database exception into a safe client response.
     * The raw driver message is logged, never sent to the client.
     */
    public static function dbError(PDOException $e, string $fallback = 'Request could not be processed'): void
    {
        error_log('[db] ' . $e->getMessage());
        $mysqlCode = (int) ($e->errorInfo[1] ?? 0);

        switch ($mysqlCode) {
            case 1062: self::error('A record with the same unique value already exists', 409);
            case 1451: self::error('This record is in use by other records and cannot be removed', 409);
            case 1452: self::error('Referenced record does not exist', 422);
            default:   self::error($fallback, 422);
        }
    }
}
