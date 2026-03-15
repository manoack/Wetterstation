<?php
declare(strict_types=1);

/**
 * Konsolidierungs-Job
 *
 * Aggregiert Rohmesswerte (measurements), die älter als CUTOFF_HOURS sind,
 * in 15-Minuten-Buckets und schreibt sie in measurements_consolidated.
 *
 * Aufruf: php consolidate.php
 *
 * Idempotent: Kann ohne Datenverlust mehrfach aufgerufen werden.
 * Parallellauf-Schutz: Lock-Datei verhindert gleichzeitige Ausführung.
 */

define('PERIOD_SECONDS', 15 * 60);   // 15-Minuten-Bucket
define('CUTOFF_HOURS',   1);          // Nur Daten verarbeiten, die älter als 1 Stunde sind
define('LOCK_FILE',      __DIR__ . '/.consolidate.lock');
define('LOCK_MAX_AGE',   3600);       // Lock gilt max. 1 Stunde als gültig

// ---------------------------------------------------------------------------
// Parallellauf-Schutz
// ---------------------------------------------------------------------------
if (file_exists(LOCK_FILE)) {
    $lockAge = time() - (int)filemtime(LOCK_FILE);
    if ($lockAge < LOCK_MAX_AGE) {
        log_msg("Lock file exists (age: {$lockAge}s). Another job may be running. Exiting.");
        exit(1);
    }
    log_msg("Stale lock file found (age: {$lockAge}s). Removing and continuing.");
}

file_put_contents(LOCK_FILE, (string)getmypid());

// ---------------------------------------------------------------------------
// Hauptprogramm
// ---------------------------------------------------------------------------
try {
    require dirname(__DIR__) . '/config/database.php';

    $db = Database::connect();

    // Zeitgrenze: Nur Messwerte verarbeiten, die älter als CUTOFF_HOURS sind.
    // Dadurch sind alle 15-Minuten-Buckets vor dieser Grenze abgeschlossen.
    $cutoff = (new DateTimeImmutable())
        ->modify('-' . CUTOFF_HOURS . ' hour')
        ->format('Y-m-d H:i:s');

    log_msg("Starting consolidation. Cutoff: {$cutoff}");

    // Alle aktiven Sensoren mit ihrem Typ laden
    $sensors = $db->query(
        'SELECT s.id         AS sensor_id,
                s.reporting_type,
                st.value_type
         FROM sensors s
         JOIN sensor_types st ON st.id = s.sensor_type_id
         WHERE s.is_active = 1'
    )->fetchAll(PDO::FETCH_ASSOC);

    // Upsert-Statement: sichert Idempotenz bei Mehrfachausführung
    $upsert = $db->prepare(
        "INSERT INTO measurements_consolidated
             (sensor_id, period, period_start,
              avg_value, min_value, max_value, sum_value, sample_count)
         VALUES (?, '15min', ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
             avg_value    = VALUES(avg_value),
             min_value    = VALUES(min_value),
             max_value    = VALUES(max_value),
             sum_value    = VALUES(sum_value),
             sample_count = VALUES(sample_count)"
    );

    $totalUpserted = 0;

    foreach ($sensors as $sensor) {
        $sensorId      = (int)$sensor['sensor_id'];
        $valueType     = $sensor['value_type'];    // absolute | cumulative
        $reportingType = $sensor['reporting_type']; // delta | counter

        // Letzten bereits konsolidierten Bucket für diesen Sensor ermitteln.
        // Wir starten einen Bucket vorher, um den letzten Bucket bei einem
        // vorzeitig abgebrochenen Lauf erneut vollständig zu verarbeiten.
        $lastStmt = $db->prepare(
            "SELECT MAX(period_start) AS last_period
             FROM measurements_consolidated
             WHERE sensor_id = ? AND period = '15min'"
        );
        $lastStmt->execute([$sensorId]);
        $lastPeriod = $lastStmt->fetchColumn();

        $fromCondition = '';
        $params        = [$sensorId, $cutoff];

        if ($lastPeriod) {
            // Einen Bucket zurückgehen, damit ein ggf. unvollständiger
            // letzter Bucket erneut korrekt berechnet wird.
            $resumeFrom    = date('Y-m-d H:i:s', strtotime($lastPeriod) - PERIOD_SECONDS);
            $fromCondition = ' AND recorded_at >= ?';
            $params[]      = $resumeFrom;
        }

        // Rohdaten in 15-Minuten-Buckets aggregieren
        $aggStmt = $db->prepare(
            "SELECT
                FROM_UNIXTIME(
                    FLOOR(UNIX_TIMESTAMP(recorded_at) / " . PERIOD_SECONDS . ")
                    * " . PERIOD_SECONDS . "
                )                            AS period_start,
                AVG(value)                   AS avg_val,
                MIN(value)                   AS min_val,
                MAX(value)                   AS max_val,
                SUM(value)                   AS sum_val,
                COUNT(*)                     AS sample_count
             FROM measurements
             WHERE sensor_id = ?
               AND recorded_at < ?
               {$fromCondition}
             GROUP BY period_start
             ORDER BY period_start ASC"
        );
        $aggStmt->execute($params);
        $buckets = $aggStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($buckets as $bucket) {
            if ($valueType === 'absolute') {
                // Absolutwert: Durchschnitt, Min, Max
                $upsert->execute([
                    $sensorId,
                    $bucket['period_start'],
                    round((float)$bucket['avg_val'], 4),
                    round((float)$bucket['min_val'], 4),
                    round((float)$bucket['max_val'], 4),
                    null,
                    (int)$bucket['sample_count'],
                ]);
            } else {
                // Summenwert
                if ($reportingType === 'counter') {
                    // Zählerstand: Verbrauch = MAX − MIN im Bucket.
                    // Funktioniert solange kein Zähler-Reset innerhalb
                    // eines 15-Minuten-Fensters auftritt.
                    $sumVal = round((float)$bucket['max_val'] - (float)$bucket['min_val'], 4);
                } else {
                    // Delta: Gerät meldet bereits Intervall-Werte → summieren
                    $sumVal = round((float)$bucket['sum_val'], 4);
                }

                $upsert->execute([
                    $sensorId,
                    $bucket['period_start'],
                    null,
                    null,
                    null,
                    $sumVal,
                    (int)$bucket['sample_count'],
                ]);
            }

            $totalUpserted++;
        }
    }

    log_msg("Consolidation complete. Upserted {$totalUpserted} record(s).");
    exit(0);

} catch (Throwable $e) {
    log_msg('ERROR: ' . $e->getMessage());
    exit(1);

} finally {
    if (file_exists(LOCK_FILE)) {
        unlink(LOCK_FILE);
    }
}

// ---------------------------------------------------------------------------
// Hilfsfunktion
// ---------------------------------------------------------------------------
function log_msg(string $msg): void
{
    echo date('Y-m-d H:i:s') . '  ' . $msg . PHP_EOL;
}
