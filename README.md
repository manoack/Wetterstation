# WetterApp

Modulares Wetterstations-System mit REST-API, Raspberry Pi Pico W und Web-Frontend.

## Module

| Modul | Verzeichnis | Technologie |
|-------|-------------|-------------|
| REST-API | `api/` | PHP 7.4+ · MariaDB · kein Framework |
| Sensor-Client | `pico/` | MicroPython (Raspberry Pi Pico W) |
| Web-Frontend | `frontend/` | HTML · CSS · JavaScript · Chart.js |
| Konsolidierung | `api/cron/` | PHP-Cron-Job (stündlich) |

## Sensoren (aktuell am Pico)

- 🌡 Temperatur + 🔵 Luftdruck (BME280, I²C)
- 🖥 CPU-Temperatur (Pico intern)
- 🌧 Niederschlag (WS1080 Tipping Bucket, GPIO-Interrupt)

## Schnellstart

```bash
# 1. Datenbank
mysql -u USER -p DBNAME < database/schema.sql
mysql -u USER -p DBNAME < database/seed.sql

# 2. API konfigurieren
cp api/config/config.example.php api/config/config.php

# 3. Frontend konfigurieren
cp frontend/config.example.js frontend/config.js

# 4. Pico konfigurieren
cp pico/secret.example.json pico/secret.json
```

Vollständige Schritt-für-Schritt-Anleitung: **[SETUP.md](SETUP.md)**

## Konfigurationsdateien (nicht im Repository)

| Datei | Vorlage |
|-------|---------|
| `api/config/config.php` | `api/config/config.example.php` |
| `pico/secret.json` | `pico/secret.example.json` |
| `frontend/config.js` | `frontend/config.example.js` |

## Cron-Job

```bash
# Einmal pro Stunde ausführen
php api/cron/consolidate.php
```

Aggregiert Rohdaten in 15-Minuten-Buckets (`measurements_consolidated`).

