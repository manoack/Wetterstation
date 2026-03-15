# Inbetriebnahme – Erste Station

Schritt-für-Schritt-Anleitung um die erste Wetterstation einzurichten.
Voraussetzungen: MariaDB, PHP 7.4+, Webserver mit mod_rewrite (Apache).

---

## 1. Datenbank einrichten

```bash
# Datenbank und Benutzer anlegen
mysql -u root -p <<'SQL'
CREATE DATABASE wetterapp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'wetterapp_user'@'localhost' IDENTIFIED BY 'SICHERES_PASSWORT';
GRANT ALL PRIVILEGES ON wetterapp.* TO 'wetterapp_user'@'localhost';
FLUSH PRIVILEGES;
SQL

# Schema und Seed-Daten einspielen
mysql -u wetterapp_user -p wetterapp < database/schema.sql
mysql -u wetterapp_user -p wetterapp < database/seed.sql
```

---

## 2. API konfigurieren

```bash
cp api/config/config.example.php api/config/config.php
```

`api/config/config.php` öffnen und befüllen:
```php
'host' => 'localhost',
'name' => 'wetterapp',
'user' => 'wetterapp_user',
'pass' => 'SICHERES_PASSWORT',
```

Webserver-Root auf das Verzeichnis `api/` zeigen lassen (oder Subdomain/Unterordner).
`mod_rewrite` muss aktiv sein (`.htaccess` ist vorhanden).

---

## 3. Admin-Key erstellen

Da noch kein Admin-Key existiert, einmalig direkt in der Datenbank eintragen:

```sql
INSERT INTO api_keys (api_key, role, name)
VALUES ('DEIN_SICHERER_ADMIN_KEY', 'admin', 'Haupt-Admin');
```

> Den Key mindestens 32 Zeichen lang wählen. Unter Linux: `openssl rand -hex 32`

---

## 4. Station anlegen

```bash
curl -s -X POST https://DEINE-API-URL/api/stations \
  -H "X-API-Key: DEIN_SICHERER_ADMIN_KEY" \
  -H "Content-Type: application/json" \
  -d '{"name": "Garten", "location": "Südseite Haus"}' | jq .
```

**Antwort:**
```json
{
  "id": 1,
  "api_key": "abc123...DEVICE_KEY",
  "message": "Station created. Store the api_key securely — it will not be shown again."
}
```

> ⚠️ Den `api_key` sofort sichern – er wird nicht erneut angezeigt!

---

## 5. Sensoren anlegen

Zuerst die IDs der benötigten Sensortypen nachschlagen:

```bash
# Alle sensor_types in der DB anzeigen
mysql -u wetterapp_user -p wetterapp \
  -e "SELECT id, slug, label, unit, value_type FROM sensor_types;"
```

Dann je Sensor einen Eintrag anlegen (Beispiel für Raspberry Pi Pico mit BME280 + WS1080):

```bash
API="https://DEINE-API-URL/api"
ADMIN_KEY="DEIN_SICHERER_ADMIN_KEY"
STATION_ID=1

# Temperatur (BME280) – sensor_type_id aus obiger Abfrage
curl -s -X POST "$API/sensors" \
  -H "X-API-Key: $ADMIN_KEY" -H "Content-Type: application/json" \
  -d '{"station_id": '$STATION_ID', "sensor_type_id": 1, "name": "BME280 Außen", "model": "BME280", "reporting_type": "delta"}' | jq .

# Luftdruck (BME280)
curl -s -X POST "$API/sensors" \
  -H "X-API-Key: $ADMIN_KEY" -H "Content-Type: application/json" \
  -d '{"station_id": '$STATION_ID', "sensor_type_id": 3, "name": "BME280 Außen", "model": "BME280", "reporting_type": "delta"}' | jq .

# CPU-Temperatur (Pico intern)
curl -s -X POST "$API/sensors" \
  -H "X-API-Key: $ADMIN_KEY" -H "Content-Type: application/json" \
  -d '{"station_id": '$STATION_ID', "sensor_type_id": 2, "name": "Pico intern", "reporting_type": "delta"}' | jq .

# Niederschlag (WS1080 Tipping Bucket) – cumulative, delta
curl -s -X POST "$API/sensors" \
  -H "X-API-Key: $ADMIN_KEY" -H "Content-Type: application/json" \
  -d '{"station_id": '$STATION_ID', "sensor_type_id": 9, "name": "WS1080 Regen", "model": "WS1080", "reporting_type": "delta"}' | jq .
```

---

## 6. Read-Key für das Frontend erstellen

```bash
curl -s -X POST "$API/api-keys" \
  -H "X-API-Key: $ADMIN_KEY" -H "Content-Type: application/json" \
  -d '{"role": "read", "name": "Frontend"}' | jq .
```

> ⚠️ Auch diesen Key sofort sichern.

---

## 7. Raspberry Pi Pico W einrichten

```bash
# Vorlage kopieren
cp pico/secret.example.json pico/secret.json
```

`pico/secret.json` befüllen:
```json
{
  "wifi":     { "ssid": "MeinNetzwerk", "password": "MeinPasswort" },
  "api":      { "url": "https://DEINE-API-URL/api/data", "key": "abc123...DEVICE_KEY" },
  "interval_seconds": 60,
  "bme280":   { "sda_pin": 4, "scl_pin": 5, "address": "0x76" },
  "rain_pin": 15
}
```

Alle Dateien aus `pico/` auf den Pico übertragen (z. B. mit [Thonny](https://thonny.org/)):

```
main.py
secret.json
lib/bme280.py
lib/wifi_manager.py
lib/rain_sensor.py
lib/api_client.py
```

Pico neu starten – er verbindet sich automatisch und beginnt Daten zu senden.

**Prüfen ob Daten ankommen:**
```bash
curl -s "$API/measurements?station_id=1&type=temperature&period=raw&limit=5" \
  -H "X-API-Key: $READ_KEY" | jq .data
```

---

## 8. Frontend einrichten

```bash
cp frontend/config.example.js frontend/config.js
```

`frontend/config.js` befüllen:
```js
const CONFIG = {
    apiUrl:    'https://DEINE-API-URL/api',
    apiKey:    'READ_KEY',
    stationId: 1,
};
```

`frontend/` auf beliebiges Webhosting hochladen (statisch, kein PHP nötig).
`index.html` im Browser öffnen.

---

## 9. Cron-Job einrichten

Einmal pro Stunde `api/cron/consolidate.php` aufrufen.
Entweder über den Hosting-Cron-Manager oder:

```bash
# Beispiel crontab -e Eintrag
0 * * * * php /pfad/zu/api/cron/consolidate.php >> /var/log/wetterapp-cron.log 2>&1
```

---

## Übersicht aller Zugangsdaten

| Datei | Inhalt | Nie committen |
|-------|--------|:---:|
| `api/config/config.php` | DB-Credentials | ✓ |
| `pico/secret.json` | WiFi, Device-API-Key, Pins | ✓ |
| `frontend/config.js` | Read-Key, Station-ID | ✓ |
