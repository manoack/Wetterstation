<?php

class ApiKeyController
{
    /** GET /api/api-keys — Auth: admin */
    public function index(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $rows = Database::connect()
            ->query('SELECT id, role, name, is_active, created_at FROM api_keys ORDER BY created_at DESC')
            ->fetchAll();

        // api_key selbst wird nie ausgegeben
        Response::json($rows);
    }

    /** POST /api/api-keys — Auth: admin */
    public function create(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $body    = Validation::jsonBody();
        $missing = Validation::requireFields($body, ['role', 'name']);
        if ($missing) {
            Response::error('MISSING_FIELDS', 'Missing required fields: ' . implode(', ', $missing), 422);
        }

        if (!in_array($body['role'], ['read', 'admin'], true)) {
            Response::error('INVALID_PARAM', 'role must be read or admin.', 422);
        }

        $key  = bin2hex(random_bytes(32));
        $db   = Database::connect();
        $stmt = $db->prepare('INSERT INTO api_keys (api_key, role, name) VALUES (?, ?, ?)');
        $stmt->execute([$key, $body['role'], $body['name']]);

        Response::json([
            'id'      => (int)$db->lastInsertId(),
            'api_key' => $key,
            'role'    => $body['role'],
            'message' => 'Store the api_key securely — it will not be shown again.',
        ], 201);
    }

    /** DELETE /api/api-keys/{id} — Auth: admin */
    public function delete(Auth $auth, int $id): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare('UPDATE api_keys SET is_active = 0 WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) Response::notFound("API key {$id} not found.");

        Response::json(['status' => 'ok', 'id' => $id]);
    }
}
