"""
WetterApp – Raspberry Pi Pico W
Hauptprogramm: Sensoren auslesen und Daten an die API senden.
"""

import json
import utime
from machine import ADC, I2C, Pin

from lib.bme280       import BME280
from lib.rain_sensor  import RainSensor
from lib.wifi_manager import WiFiManager
from lib.api_client   import ApiClient

# ---------------------------------------------------------------------------
# Konfiguration laden
# ---------------------------------------------------------------------------

def load_config() -> dict:
    with open('secret.json', 'r') as f:
        return json.load(f)


# ---------------------------------------------------------------------------
# CPU-Temperatur (interner Pico-Sensor, ADC Kanal 4)
# ---------------------------------------------------------------------------

_adc_temp        = ADC(4)
_TEMP_CONVERSION = 3.3 / 65535

def read_cpu_temperature() -> float:
    voltage = _adc_temp.read_u16() * _TEMP_CONVERSION
    return round(27.0 - (voltage - 0.706) / 0.001721, 2)


# ---------------------------------------------------------------------------
# ISO-8601-Timestamp
# ---------------------------------------------------------------------------

def now_iso() -> str:
    # Für Produktionseinsatz empfiehlt sich ein NTP-Sync beim Start.
    t = utime.localtime()
    return "{:04d}-{:02d}-{:02d}T{:02d}:{:02d}:{:02d}".format(*t[:6])


# ---------------------------------------------------------------------------
# Sensor-Initialisierung aus sensors-Konfigurationsblock
# ---------------------------------------------------------------------------

def init_bme280(sensor_cfg: dict):
    """Gibt initialisiertes BME280-Objekt zurück oder None bei Fehler/disabled."""
    if not sensor_cfg.get('enabled', True):
        print("BME280: deaktiviert")
        return None

    i2c = I2C(
        int(sensor_cfg.get('i2c_bus', 0)),
        sda=Pin(int(sensor_cfg.get('sda_pin', 4))),
        scl=Pin(int(sensor_cfg.get('scl_pin', 5))),
        freq=400_000,
    )
    address = int(sensor_cfg.get('address', '0x76'), 16)

    try:
        bme = BME280(i2c, address=address)
        print(f"BME280: I2C{sensor_cfg.get('i2c_bus', 0)} "
              f"SDA=GP{sensor_cfg.get('sda_pin', 4)} "
              f"SCL=GP{sensor_cfg.get('scl_pin', 5)} "
              f"Adresse=0x{address:02x}")
        return bme
    except RuntimeError as e:
        print("BME280: nicht gefunden –", e)
        return None


def init_rain(sensor_cfg: dict):
    """Gibt initialisierten RainSensor zurück oder None bei disabled."""
    if not sensor_cfg.get('enabled', True):
        print("Regensensor: deaktiviert")
        return None

    pin        = int(sensor_cfg.get('pin', 15))
    mm_per_tip = float(sensor_cfg.get('mm_per_tip', 0.3))
    print(f"Regensensor: GP{pin}, {mm_per_tip} mm/Kipp")
    return RainSensor(pin, mm_per_tip)


# ---------------------------------------------------------------------------
# Hauptprogramm
# ---------------------------------------------------------------------------

def main():
    print("WetterApp Pico – Start")

    try:
        cfg = load_config()
    except OSError:
        print("FEHLER: secret.json nicht gefunden. "
              "Bitte secret.example.json kopieren und ausfüllen.")
        return

    interval = int(cfg.get('interval_seconds', 60))
    max_buf  = int(cfg.get('buffer_max_entries', 500))
    sensors  = cfg.get('sensors', {})

    # Sensoren initialisieren
    bme      = init_bme280(sensors.get('bme280', {}))
    rain     = init_rain(sensors.get('rain', {}))
    cpu_on   = sensors.get('cpu_temp', {}).get('enabled', True)

    if not cpu_on:
        print("CPU-Temperatur: deaktiviert")

    # WiFi + API-Client
    wifi = WiFiManager(cfg['wifi']['ssid'], cfg['wifi']['password'])
    api  = ApiClient(cfg['api']['url'], cfg['api']['key'], max_entries=max_buf)

    print(f"Messintervall: {interval}s")

    # ---------------------------------------------------------------------------
    # Hauptschleife
    # ---------------------------------------------------------------------------
    while True:
        loop_start = utime.ticks_ms()
        readings   = {}

        # BME280 auslesen
        if bme is not None:
            try:
                bme_data = bme.read()
                readings['temperature'] = bme_data['temperature']
                readings['pressure']    = bme_data['pressure']
            except Exception as e:
                print("BME280 Lesefehler –", e)

        # CPU-Temperatur
        if cpu_on:
            try:
                readings['temperature_cpu'] = read_cpu_temperature()
            except Exception as e:
                print("CPU-Temp Fehler –", e)

        # Regen (nur senden wenn > 0)
        if rain is not None:
            rain_mm = rain.read_and_reset()
            if rain_mm > 0:
                readings['rainfall'] = rain_mm

        # Senden
        if readings:
            if wifi.ensure_connected():
                recorded_at = now_iso()
                api.send(readings, recorded_at)
                print(f"{recorded_at} | {readings}")
            else:
                print("Kein WiFi – Messung wird gepuffert")
                api._buffer_append({'recorded_at': now_iso(), 'readings': readings})
        else:
            print("Keine Messwerte – Übertragung übersprungen")

        # Auf nächstes Intervall warten (Ausführungszeit abziehen)
        elapsed  = utime.ticks_diff(utime.ticks_ms(), loop_start)
        sleep_ms = max(0, interval * 1000 - elapsed)
        utime.sleep_ms(sleep_ms)


# ---------------------------------------------------------------------------
# Einstiegspunkt
# ---------------------------------------------------------------------------
if __name__ == '__main__':
    main()
