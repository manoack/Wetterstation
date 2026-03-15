<?php

class SensorController
{
    /** GET /api/sensors?station_id= — Auth: read, admin */
    public function index(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_READ, Auth::ROLE_ADMIN);

        $stationId = filter_input(INPUT_GET, 'station_id', FILTER_VALIDATE_INT);
        if (!$stationId) {
            Response::error('MISSING_PARAM', 'station_id is required.', 422);
        }

        $db   = Database::connect();
        $stmt = $db->prepare(
            'SELECT s.id, s.name, s.model, s.reporting_type, s.created_at,
                    st.slug, st.label, st.unit, st.value_type
             FROM sensors s
             JOIN sensor_types st ON st.id = s.sensor_type_id
             WHERE s.station_id = ? AND s.is_active = 1
             ORDER BY st.slug'
        );
        $stmt->execute([$stationId]);

        Response::json($stmt->fetchAll());
    }

    /** POST /api/sensors — Auth: admin */
    public function create(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $body    = Validation::jsonBody();
        $missing = Validation::requireFields($body, ['station_id', 'sensor_type_id', 'name']);
        if ($missing) {
            Response::error('MISSING_FIELDS', 'Missing required fields: ' . implode(', ', $missing), 422);
        }

        $reportingType = $body['reporting_type'] ?? 'delta';
        if (!in_array($reportingType, ['delta', 'counter'], true)) {
            Response::error('INVALID_PARAM', 'reporting_type must be delta or counter.', 422);
        }

        $db = Database::connect();

        // Prüfe ob Station existiert
        $stmt = $db->prepare('SELECT id FROM stations WHERE id = ? AND is_active = 1');
        $stmt->execute([$body['station_id']]);
        if (!$stmt->fetch()) Response::notFound("Station {$body['station_id']} not found.");

        // Prüfe ob sensor_type existiert
        $stmt = $db->prepare('SELECT id FROM sensor_types WHERE id = ?');
        $stmt->execute([$body['sensor_type_id']]);
        if (!$stmt->fetch()) Response::notFound("Sensor type {$body['sensor_type_id']} not found.");

        try {
            $stmt = $db->prepare(
                'INSERT INTO sensors (station_id, sensor_type_id, name, model, reporting_type)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                (int)$body['station_id'],
                (int)$body['sensor_type_id'],
                $body['name'],
                $body['model'] ?? null,
                $reportingType,
            ]);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate')) {
                Response::error(
                    'DUPLICATE_SENSOR',
                    'A sensor of this type already exists for this station.',
                    409
                );
            }
            throw $e;
        }

        Response::json(['id' => (int)$db->lastInsertId()], 201);
    }

    /** PUT /api/sensors/{id} — Auth: admin */
    public function update(Auth $auth, int $id): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare('SELECT id FROM sensors WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) Response::notFound("Sensor {$id} not found.");

        $body    = Validation::jsonBody();
        $allowed = ['name', 'model', 'reporting_type'];
        $set     = [];
        $params  = [];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $body)) {
                if ($field === 'reporting_type' && !in_array($body[$field], ['delta', 'counter'], true)) {
                    Response::error('INVALID_PARAM', 'reporting_type must be delta or counter.', 422);
                }
                $set[]    = "`{$field}` = ?";
                $params[] = $body[$field];
            }
        }

        if (empty($set)) {
            Response::error('NO_CHANGES', 'No updatable fields provided.', 422);
        }

        $params[] = $id;
        $db->prepare('UPDATE sensors SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($params);

        Response::json(['status' => 'ok', 'id' => $id]);
    }

    /** DELETE /api/sensors/{id} — Auth: admin */
    public function delete(Auth $auth, int $id): void
    {
        $auth->requireRole(Auth::ROLE_ADMIN);

        $db   = Database::connect();
        $stmt = $db->prepare('UPDATE sensors SET is_active = 0 WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) Response::notFound("Sensor {$id} not found.");

        Response::json(['status' => 'ok', 'id' => $id]);
    }
}
