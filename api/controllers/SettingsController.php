<?php

class SettingsController
{
    /** GET /api/stations/{id}/settings — Auth: read, admin */
    public function index(Auth $auth, int $stationId): void
    {
        $auth->requireRole(Auth::ROLE_READ, Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare('SELECT id FROM stations WHERE id = ? AND is_active = 1');
        $stmt->execute([$stationId]);
        if (!$stmt->fetch()) Response::notFound("Station {$stationId} not found.");

        $stmt = $db->prepare(
            'SELECT setting_key, setting_value, updated_at
             FROM station_settings WHERE station_id = ? ORDER BY setting_key'
        );
        $stmt->execute([$stationId]);

        $settings = [];
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = [
                'value'      => $row['setting_value'],
                'updated_at' => $row['updated_at'],
            ];
        }

        Response::json(['station_id' => $stationId, 'settings' => $settings]);
    }

    /**
     * PUT /api/stations/{id}/settings — Auth: admin
     * Bulk-Update: alle gesendeten Keys werden gesetzt (INSERT OR UPDATE).
     * Nicht gesendete Keys bleiben unberührt.
     */
    public function update(Auth $auth, int $stationId): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare('SELECT id FROM stations WHERE id = ? AND is_active = 1');
        $stmt->execute([$stationId]);
        if (!$stmt->fetch()) Response::notFound("Station {$stationId} not found.");

        $body = Validation::jsonBody();
        if (empty($body)) {
            Response::error('EMPTY_BODY', 'No settings provided.', 422);
        }

        $upsert = $db->prepare(
            'INSERT INTO station_settings (station_id, setting_key, setting_value)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );

        foreach ($body as $key => $value) {
            $upsert->execute([$stationId, (string)$key, (string)$value]);
        }

        Response::json(['status' => 'ok', 'updated' => count($body)]);
    }
}
