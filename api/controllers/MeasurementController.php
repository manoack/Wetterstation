<?php

class MeasurementController
{
    /**
     * GET /api/measurements?station_id=&type=&from=&to=&period=&limit=
     * Auth: read oder admin
     */
    public function index(Auth $auth): void
    {
        $auth->requireRole(Auth::ROLE_READ, Auth::ROLE_ADMIN);

        $stationId = filter_input(INPUT_GET, 'station_id', FILTER_VALIDATE_INT);
        $type      = trim($_GET['type'] ?? '');
        $period    = $_GET['period'] ?? 'raw';
        $limit     = min((int)($_GET['limit'] ?? 500), 5000);

        if (!$stationId || $stationId < 1) {
            Response::error('MISSING_PARAM', 'station_id is required and must be a positive integer.', 422);
        }
        if (empty($type)) {
            Response::error('MISSING_PARAM', 'type (sensor slug) is required.', 422);
        }
        if (!in_array($period, ['raw', '15min', 'hour', 'day', 'month'], true)) {
            Response::error('INVALID_PARAM', 'period must be one of: raw, 15min, hour, day, month.', 422);
        }

        // Zeitraum
        $from = null;
        $to   = null;

        if (!empty($_GET['from'])) {
            $dt = Validation::parseDateTime($_GET['from']);
            if (!$dt) Response::error('INVALID_PARAM', 'from must be ISO 8601 format.', 422);
            $from = $dt->format('Y-m-d H:i:s');
        }
        if (!empty($_GET['to'])) {
            $dt = Validation::parseDateTime($_GET['to']);
            if (!$dt) Response::error('INVALID_PARAM', 'to must be ISO 8601 format.', 422);
            $to = $dt->format('Y-m-d H:i:s');
        }

        $db = Database::connect();

        // Sensor + sensor_type ermitteln
        $stmt = $db->prepare(
            'SELECT s.id AS sensor_id, st.value_type, st.unit, st.label
             FROM sensors s
             JOIN sensor_types st ON st.id = s.sensor_type_id
             WHERE s.station_id = ? AND st.slug = ? AND s.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([$stationId, $type]);
        $sensor = $stmt->fetch();

        if (!$sensor) {
            Response::notFound("No active sensor of type '{$type}' found for station {$stationId}.");
        }

        $sensorId  = (int)$sensor['sensor_id'];
        $valueType = $sensor['value_type'];

        if ($period === 'raw') {
            $sort = ($_GET['sort'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            $data = $this->fetchRaw($db, $sensorId, $from, $to, $limit, $sort);
        } else {
            $data = $this->fetchConsolidated($db, $sensorId, $valueType, $period, $from, $to, $limit);
        }

        Response::json([
            'station_id'  => $stationId,
            'sensor_type' => $type,
            'label'       => $sensor['label'],
            'unit'        => $sensor['unit'],
            'period'      => $period,
            'count'       => count($data),
            'data'        => $data,
        ]);
    }

    private function fetchRaw(PDO $db, int $sensorId, ?string $from, ?string $to, int $limit, string $sort = 'asc'): array
    {
        $conditions = ['sensor_id = ?'];
        $params     = [$sensorId];

        if ($from) { $conditions[] = 'recorded_at >= ?'; $params[] = $from; }
        if ($to)   { $conditions[] = 'recorded_at <= ?'; $params[] = $to;   }

        $order = $sort === 'desc' ? 'DESC' : 'ASC';
        $where = implode(' AND ', $conditions);
        $stmt  = $db->prepare(
            "SELECT recorded_at, value
             FROM measurements
             WHERE {$where}
             ORDER BY recorded_at {$order}
             LIMIT ?"
        );
        $params[] = $limit;
        $stmt->execute($params);

        return array_map(fn($r) => [
            'recorded_at' => $r['recorded_at'],
            'value'       => (float)$r['value'],
        ], $stmt->fetchAll());
    }

    private function fetchConsolidated(
        PDO $db, int $sensorId, string $valueType,
        string $period, ?string $from, ?string $to, int $limit
    ): array {
        $conditions = ['sensor_id = ?', 'period = ?'];
        $params     = [$sensorId, $period];

        if ($from) { $conditions[] = 'period_start >= ?'; $params[] = $from; }
        if ($to)   { $conditions[] = 'period_start <= ?'; $params[] = $to;   }

        $where = implode(' AND ', $conditions);
        $stmt  = $db->prepare(
            "SELECT period_start, avg_value, min_value, max_value, sum_value, sample_count
             FROM measurements_consolidated
             WHERE {$where}
             ORDER BY period_start ASC
             LIMIT ?"
        );
        $params[] = $limit;
        $stmt->execute($params);

        return array_map(function ($r) use ($valueType) {
            $row = ['period_start' => $r['period_start'], 'samples' => (int)$r['sample_count']];
            if ($valueType === 'absolute') {
                $row['avg'] = $r['avg_value'] !== null ? (float)$r['avg_value'] : null;
                $row['min'] = $r['min_value'] !== null ? (float)$r['min_value'] : null;
                $row['max'] = $r['max_value'] !== null ? (float)$r['max_value'] : null;
            } else {
                $row['sum'] = $r['sum_value'] !== null ? (float)$r['sum_value'] : null;
            }
            return $row;
        }, $stmt->fetchAll());
    }
}
