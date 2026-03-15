"""
WetterApp – Raspberry Pi Pico W
Hauptprogramm: Sensoren auslesen und Daten an die API senden.
"""

import json
import utime
from machine import ADC, I2C, Pin

from lib.bme280      import BME280
from lib.rain_sensor import RainSensor
from lib.wifi_manager import WiFiManager
from lib.api_client  import ApiClient

# ---------------------------------------------------------------------------
# Konfiguration laden
# ---------------------------------------------------------------------------

def load_config() -> dict:
    with open('secret.json', 'r') as f:
        return json.load(f)


# ---------------------------------------------------------------------------
# CPU-Temperatur (interner Pico-Sensor, ADC Kanal 4)
# ---------------------------------------------------------------------------

_adc_temp = ADC(4)
_TEMP_CONVERSION = 3.3 / 65535

def read_cpu_temperature() -> float:
    voltage = _adc_temp.read_u16() * _TEMP_CONVERSION
    return round(27.0 - (voltage - 0.706) / 0.001721, 2)


# ---------------------------------------------------------------------------
# ISO-8601-Timestamp (ohne NTP: Laufzeit seit Boot in Sekunden)
# ---------------------------------------------------------------------------

def now_iso() -> str:
    # Falls kein NTP verfügbar: relativer Timestamp (Sekunden seit 2000-01-01)
    # Für Produktionseinsatz empfiehlt sich ein NTP-Sync beim Start.
    t = utime.localtime()
    return "{:04d}-{:02d}-{:02d}T{:02d}:{:02d}:{:02d}".format(*t[:6])


# ---------------------------------------------------------------------------
# Hauptprogramm
# ---------------------------------------------------------------------------

def main():
    print("WetterApp Pico – Start")

    # Konfiguration
    try:
        cfg = load_config()
    except OSError:
        print("FEHLER: secret.json nicht gefunden. Bitte secret.example.json kopieren und ausfüllen.")
        return

    interval  = int(cfg.get('interval_seconds', 60))
    bme_cfg   = cfg.get('bme280', {})
    rain_pin  = int(cfg.get('rain_pin', 15))
    max_buf   = int(cfg.get('buffer_max_entries', 500))

    # Sensoren initialisieren
    rain = RainSensor(rain_pin)

    i2c = I2C(
        0,
        sda=Pin(int(bme_cfg.get('sda_pin', 4))),
        scl=Pin(int(bme_cfg.get('scl_pin', 5))),
        freq=400_000,
    )
    bme_addr = int(bme_cfg.get('address', '0x76'), 16)

    try:
        bme = BME280(i2c, address=bme_addr)
        print("BME280 initialisiert")
    except RuntimeError as e:
        print("FEHLER: BME280 nicht gefunden –", e)
        bme = None

    # WiFi + API-Client
    wifi = WiFiManager(cfg['wifi']['ssid'], cfg['wifi']['password'])
    api  = ApiClient(cfg['api']['url'], cfg['api']['key'], max_entries=max_buf)

    print(f"Messintervall: {interval}s | Regen-Pin: GP{rain_pin}")

    # ---------------------------------------------------------------------------
    # Hauptschleife
    # ---------------------------------------------------------------------------
    while True:
        loop_start = utime.ticks_ms()

        # 1. Sensoren auslesen
        readings = {}

        if bme is not None:
            try:
                bme_data = bme.read()
                readings['temperature'] = bme_data['temperature']
                readings['pressure']    = bme_data['pressure']
            except Exception as e:
                print("BME280 Lesefehler –", e)

        try:
            readings['temperature_cpu'] = read_cpu_temperature()
        except Exception as e:
            print("CPU-Temp Fehler –", e)

        rain_mm = rain.read_and_reset()
        if rain_mm > 0:
            readings['rainfall'] = rain_mm

        # 2. Senden (nur wenn mindestens ein Messwert vorhanden)
        if readings:
            if wifi.ensure_connected():
                recorded_at = now_iso()
                api.send(readings, recorded_at)
                print(f"{recorded_at} | {readings}")
            else:
                print("Kein WiFi – Messung wird gepuffert")
                # Puffern ohne Zeitstempel-Sync (best effort)
                from lib.api_client import BUFFER_FILE
                api._buffer_append({'recorded_at': now_iso(), 'readings': readings})
        else:
            print("Keine Messwerte – Übertragung übersprungen")

        # 3. Auf nächstes Intervall warten (Ausführungszeit abziehen)
        elapsed = utime.ticks_diff(utime.ticks_ms(), loop_start)
        sleep_ms = max(0, interval * 1000 - elapsed)
        utime.sleep_ms(sleep_ms)


# ---------------------------------------------------------------------------
# Einstiegspunkt
# ---------------------------------------------------------------------------
if __name__ == '__main__':
    main()
