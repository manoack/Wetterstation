"""
API-Client – sendet Messwerte an die REST-API.
Puffert fehlgeschlagene Übertragungen lokal in buffer.json.
"""

import json
import utime

try:
    import urequests as requests
except ImportError:
    import requests  # Desktop-Test

BUFFER_FILE = 'buffer.json'


class ApiClient:
    def __init__(self, url: str, api_key: str, max_entries: int = 500):
        self._url        = url
        self._api_key    = api_key
        self._max        = max_entries

    # ------------------------------------------------------------------
    # Öffentliche API
    # ------------------------------------------------------------------

    def send(self, readings: dict, recorded_at: str) -> bool:
        """Versucht aktuelle Messwerte zu senden.
        Bei Fehler werden sie gepuffert.
        Gibt True zurück wenn alles erfolgreich gesendet wurde."""
        payload = {'recorded_at': recorded_at, 'readings': readings}

        # Erst gepufferte Daten senden
        if not self._flush_buffer():
            print("API: Buffer konnte nicht vollständig gesendet werden – puffere aktuelle Messung")
            self._buffer_append(payload)
            return False

        # Aktuelle Messung senden
        if not self._post(payload):
            print("API: Senden fehlgeschlagen – puffere Messung")
            self._buffer_append(payload)
            return False

        return True

    # ------------------------------------------------------------------
    # Internes
    # ------------------------------------------------------------------

    def _post(self, payload: dict) -> bool:
        """Sendet einen einzelnen Payload. Gibt True bei HTTP 2xx zurück."""
        try:
            resp = requests.post(
                self._url,
                json=payload,
                headers={
                    'Content-Type': 'application/json',
                    'X-API-Key':    self._api_key,
                },
            )
            ok = 200 <= resp.status_code < 300
            if not ok:
                print(f"API: HTTP {resp.status_code}")
            resp.close()
            return ok
        except Exception as e:
            print("API: Fehler beim Senden –", e)
            return False

    def _flush_buffer(self) -> bool:
        """Sendet alle gepufferten Einträge. Gibt True zurück wenn
        der Buffer danach leer ist (oder bereits leer war)."""
        entries = self._buffer_load()
        if not entries:
            return True

        print(f"API: Sende {len(entries)} gepufferte Einträge …")
        sent = 0
        for entry in entries:
            if not self._post(entry):
                # Ab hier können wir nicht mehr senden; Rest im Buffer lassen
                self._buffer_save(entries[sent:])
                return False
            sent += 1

        self._buffer_save([])
        print(f"API: {sent} gepufferte Einträge erfolgreich gesendet")
        return True

    # ------------------------------------------------------------------
    # Buffer-Verwaltung (buffer.json auf dem Flash)
    # ------------------------------------------------------------------

    def _buffer_load(self) -> list:
        try:
            with open(BUFFER_FILE, 'r') as f:
                return json.load(f)
        except (OSError, ValueError):
            return []

    def _buffer_save(self, entries: list):
        try:
            with open(BUFFER_FILE, 'w') as f:
                json.dump(entries, f)
        except OSError as e:
            print("API: Buffer konnte nicht gespeichert werden –", e)

    def _buffer_append(self, payload: dict):
        entries = self._buffer_load()

        if len(entries) >= self._max:
            # Ältesten Eintrag verwerfen
            entries = entries[1:]
            print(f"API: Buffer voll ({self._max}) – ältesten Eintrag verworfen")

        entries.append(payload)
        self._buffer_save(entries)
