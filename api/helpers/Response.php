<?php

class Response
{
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $code, string $message, int $status = 400): never
    {
        self::json(['status' => 'error', 'code' => $code, 'message' => $message], $status);
    }

    public static function notFound(string $message = 'Resource not found'): never
    {
        self::error('NOT_FOUND', $message, 404);
    }

    public static function unauthorized(): never
    {
        self::error('UNAUTHORIZED', 'Missing or invalid API key.', 401);
    }

    public static function forbidden(): never
    {
        self::error('FORBIDDEN', 'Insufficient permissions for this action.', 403);
    }
}
