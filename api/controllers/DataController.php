<?php

class DataController
{
    /**
     * POST /api/data
     * Empfängt Messwerte von einer Station (Auth: device-Key).
     */
    public function create(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_DEVICE);
        $stationId = $auth->getStationId();

        $body = Validation::jsonBody();

        $missing = Validation::requireFields($body, ['readings']);
        if ($missing) {
            Response::error('MISSING_FIELDS', 'Missing required field: readings.', 422);
        }

        if (!is_array($body['readings']) || empty($body['readings'])) {
            Response::error('INVALID_READINGS', 'readings must be a non-empty object.', 422);
        }

        // recorded_at: vom Gerät oder Server-Zeit
        $recordedAt = null;
        if (!empty($body['recorded_at'])) {
            $dt = Validation::parseDateTime($body['recorded_at']);
            if (!$dt) {
                Response::error('INVALID_DATETIME', 'recorded_at must be ISO 8601 format.', 422);
            }
            $recordedAt = $dt->format('Y-m-d H:i:s');
        } else {
            $recordedAt = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        }

        $db = Database::connect();

        // Bekannte Sensor-Slugs dieser Station laden
        $stmt = $db->prepare(
            'SELECT s.id AS sensor_id, st.slug
             FROM sensors s
             JOIN sensor_types st ON st.id = s.sensor_type_id
             WHERE s.station_id = ? AND s.is_active = 1'
        );
        $stmt->execute([$stationId]);
        $sensorMap = [];
        foreach ($stmt->fetchAll() as $row) {
            $sensorMap[$row['slug']] = (int)$row['sensor_id'];
        }

        $inserted = 0;
        $unknown  = [];
        $insert   = $db->prepare(
            'INSERT INTO measurements (sensor_id, value, recorded_at) VALUES (?, ?, ?)'
        );

        foreach ($body['readings'] as $slug => $value) {
            $slug = (string)$slug;

            if (!isset($sensorMap[$slug])) {
                $unknown[] = $slug;
                continue;
            }

            if (!is_numeric($value)) {
                Response::error(
                    'INVALID_VALUE',
                    "Value for '{$slug}' must be numeric.",
                    422
                );
            }

            $insert->execute([$sensorMap[$slug], $value, $recordedAt]);
            $inserted++;
        }

        if (!empty($unknown)) {
            Response::error(
                'UNKNOWN_SENSORS',
                'Unknown sensor slugs for this station: ' . implode(', ', $unknown),
                422
            );
        }

        Response::json(['status' => 'ok', 'inserted' => $inserted], 201);
    }
}
