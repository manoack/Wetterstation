<?php

class StationController
{
    /** GET /api/stations — Auth: read, admin */
    public function index(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_READ, Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $rows = $db->query(
            'SELECT s.id, s.name, s.description, s.location,
                    s.latitude, s.longitude, s.altitude_m, s.created_at,
                    GROUP_CONCAT(st.slug ORDER BY st.slug SEPARATOR \',\') AS sensor_types
             FROM stations s
             LEFT JOIN sensors se ON se.station_id = s.id AND se.is_active = 1
             LEFT JOIN sensor_types st ON st.id = se.sensor_type_id
             WHERE s.is_active = 1
             GROUP BY s.id
             ORDER BY s.name'
        )->fetchAll();

        $result = array_map(fn($r) => [
            'id'           => (int)$r['id'],
            'name'         => $r['name'],
            'description'  => $r['description'],
            'location'     => $r['location'],
            'latitude'     => $r['latitude'] !== null ? (float)$r['latitude'] : null,
            'longitude'    => $r['longitude'] !== null ? (float)$r['longitude'] : null,
            'altitude_m'   => $r['altitude_m'] !== null ? (float)$r['altitude_m'] : null,
            'sensor_types' => $r['sensor_types'] ? explode(',', $r['sensor_types']) : [],
            'created_at'   => $r['created_at'],
        ], $rows);

        Response::json($result);
    }

    /** GET /api/stations/{id} — Auth: read, admin */
    public function show(Auth $auth, int $id): void
    {
        $auth->requireRole(Auth::ROLE_READ, Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare(
            'SELECT id, name, description, location, latitude, longitude, altitude_m, created_at
             FROM stations WHERE id = ? AND is_active = 1'
        );
        $stmt->execute([$id]);
        $station = $stmt->fetch();

        if (!$station) Response::notFound("Station {$id} not found.");

        $station['id']         = (int)$station['id'];
        $station['latitude']   = $station['latitude']  !== null ? (float)$station['latitude']  : null;
        $station['longitude']  = $station['longitude'] !== null ? (float)$station['longitude'] : null;
        $station['altitude_m'] = $station['altitude_m']!== null ? (float)$station['altitude_m']: null;

        // Sensoren
        $stmt = $db->prepare(
            'SELECT s.id, s.name, s.model, s.reporting_type, st.slug, st.label, st.unit, st.value_type
             FROM sensors s JOIN sensor_types st ON st.id = s.sensor_type_id
             WHERE s.station_id = ? AND s.is_active = 1 ORDER BY st.slug'
        );
        $stmt->execute([$id]);
        $station['sensors'] = $stmt->fetchAll();

        // Einstellungen
        $stmt = $db->prepare('SELECT setting_key, setting_value FROM station_settings WHERE station_id = ?');
        $stmt->execute([$id]);
        $settings = [];
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        $station['settings'] = $settings;

        Response::json($station);
    }

    /** POST /api/stations — Auth: admin */
    public function create(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $body    = Validation::jsonBody();
        $missing = Validation::requireFields($body, ['name']);
        if ($missing) {
            Response::error('MISSING_FIELDS', 'Missing required fields: ' . implode(', ', $missing), 422);
        }

        $apiKey = bin2hex(random_bytes(32));

        $db   = Database::connect();
        $stmt = $db->prepare(
            'INSERT INTO stations (name, description, location, latitude, longitude, altitude_m, api_key)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $body['name'],
            $body['description'] ?? null,
            $body['location']    ?? null,
            $body['latitude']    ?? null,
            $body['longitude']   ?? null,
            $body['altitude_m']  ?? null,
            $apiKey,
        ]);

        Response::json([
            'id'      => (int)$db->lastInsertId(),
            'api_key' => $apiKey,
            'message' => 'Station created. Store the api_key securely — it will not be shown again.',
        ], 201);
    }

    /** PUT /api/stations/{id} — Auth: admin */
    public function update(Auth $auth, int $id): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare('SELECT id FROM stations WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) Response::notFound("Station {$id} not found.");

        $body    = Validation::jsonBody();
        $allowed = ['name', 'description', 'location', 'latitude', 'longitude', 'altitude_m'];
        $set     = [];
        $params  = [];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $body)) {
                $set[]    = "`{$field}` = ?";
                $params[] = $body[$field];
            }
        }

        if (empty($set)) {
            Response::error('NO_CHANGES', 'No updatable fields provided.', 422);
        }

        $params[] = $id;
        $db->prepare('UPDATE stations SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($params);

        Response::json(['status' => 'ok', 'id' => $id]);
    }

    /** DELETE /api/stations/{id} — Auth: admin */
    public function delete(Auth $auth, int $id): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare('UPDATE stations SET is_active = 0 WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) Response::notFound("Station {$id} not found.");

        Response::json(['status' => 'ok', 'id' => $id]);
    }
}
