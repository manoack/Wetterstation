# WetterApp – Copilot Instructions

## Architektur

Drei eigenständige Module, die über eine REST-API kommunizieren:

```
pico/          MicroPython auf Raspberry Pi Pico W
               → HTTP POST /api/data (X-API-Key: device-key)

api/           PHP 7.4+ / MariaDB, kein Framework
               → empfängt Sensordaten, stellt sie bereit

frontend/      Reines HTML/CSS/JavaScript
               → liest Daten über GET-Endpunkte (X-API-Key: read-key)

api/cron/      PHP-Cron-Skript, einmal pro Stunde ausgeführt
               → aggregiert Rohdaten in measurements_consolidated
```

## Datenbank-Schema (MariaDB)

```
stations          Physische Geräte; enthält device API-Key
station_settings  Key-Value-Einstellungen pro Station
sensor_types      Lookup: slug, unit, value_type (absolute|cumulative)
sensors           Zuordnung station ↔ sensor_type; reporting_type (delta|counter)
api_keys          Read- und Admin-Keys (device-Keys liegen in stations.api_key)
measurements      Rohdaten (BIGINT id, wächst schnell)
measurements_consolidated  15-min-Aggregate für schnelle Frontend-Abfragen
```

**Schlüsselkonzept `value_type` + `reporting_type`:**
- `absolute` → Konsolidierung: avg/min/max (Temperatur, Druck …)
- `cumulative` + `delta` → Konsolidierung: sum der gemeldeten Intervallwerte
- `cumulative` + `counter` → Konsolidierung: MAX−MIN pro Bucket (Zählerstand-Delta)

## PHP-API – Konventionen

**Kein Framework.** Front-Controller-Pattern: alle Requests → `api/index.php` → Controller.

```
api/
  index.php              Router (URL parsen, Controller dispatchen)
  middleware/Auth.php    X-API-Key auflösen → Rolle: device | read | admin
  controllers/           je ein Controller pro Ressource
  helpers/Response.php   Response::json() / Response::error() — rufen exit auf
  helpers/Validation.php Validation::jsonBody(), requireFields(), parseDateTime()
  config/database.php    Database::connect() → PDO-Singleton
  cron/consolidate.php   Konsolidierungs-Job
```

**Response-Helfer immer nutzen** – sie setzen Header und rufen `exit` auf:
```php
Response::json($data, 201);
Response::error('INVALID_PARAM', 'Nachricht.', 422);
Response::notFound();
Response::unauthorized();   // 401
Response::forbidden();      // 403
```

**Controller-Struktur:**
```php
public function create(Auth $auth): void
{
    $auth->requireRole(Auth::ROLE_ADMIN);   // immer zuerst
    $body = Validation::jsonBody();
    $missing = Validation::requireFields($body, ['name']);
    if ($missing) Response::error('MISSING_FIELDS', implode(', ', $missing), 422);
    // … PDO …
    Response::json(['id' => $id], 201);
}
```

**Authentifizierung:**
- Header: `X-API-Key: {key}`
- `Auth::resolve()` wird im Router aufgerufen, bevor der Controller dispatcht wird
- Device-Keys → `stations.api_key` (identifiziert Station direkt)
- Read/Admin-Keys → Tabelle `api_keys`

**POST /api/data – Sensor-Slug-Auflösung:**
Der Pico sendet `"readings": { "temperature": 21.5 }`. Die API löst den Slug
über `station_id` (aus Device-Key) + `sensor_types.slug` zu einer `sensor_id` auf.
Unbekannte Slugs → 422.

## Konsolidierungs-Job (`api/cron/consolidate.php`)

- Verarbeitet Messwerte, die älter als 1 Stunde sind (CUTOFF_HOURS)
- Bildet 15-Minuten-Buckets: `FLOOR(UNIX_TIMESTAMP / 900) * 900`
- Schreibt via `INSERT … ON DUPLICATE KEY UPDATE` → idempotent
- Lock-Datei `.consolidate.lock` verhindert parallele Ausführung
- Der letzte bereits konsolidierte Bucket wird immer neu berechnet (Resume-Logik)

## Frontend – Konventionen

- Konfiguration ausschließlich in `frontend/config.js` (nicht im Repo):
  `CONFIG.apiUrl`, `CONFIG.apiKey`, `CONFIG.stationId`
- Sensor-Liste wird dynamisch von `GET /api/stations/{id}` geladen
- `value_type === 'cumulative'` → Balkendiagramm; sonst Liniengraph
- `getSensorMeta(slug)` in `charts.js` liefert Farbe und Icon pro Sensor-Slug
- Auto-Refresh (60s) aktualisiert aktuelle Werte immer; Charts nur bei Tagesansicht auf „heute"

## MicroPython-Client (Pico)

- Konfiguration in `pico/secret.json` (nicht im Repo), Vorlage: `secret.example.json`
- `RainSensor.read_and_reset()` gibt Delta in mm zurück und setzt Zähler zurück
- Offline-Puffer: `buffer.json` auf dem Pico-Flash (max. 500 Einträge per Config)
- Buffered data wird vor der aktuellen Messung gesendet

## Geheimhaltung – nie committen

| Datei | Inhalt |
|-------|--------|
| `api/config/config.php` | DB-Zugangsdaten |
| `pico/secret.json` | WiFi + API-Key + Pin-Config |
| `frontend/config.js` | Read-API-Key + stationId |

Alle drei sind in `.gitignore` eingetragen. Vorlagen: `*.example.*`-Dateien.

## Datenbank-Befehle

```bash
# Schema + Seed einspielen
mysql -u USER -p DBNAME < database/schema.sql
mysql -u USER -p DBNAME < database/seed.sql

# Konsolidierung manuell anstoßen
php api/cron/consolidate.php
```
