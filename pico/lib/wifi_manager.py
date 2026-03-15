"""
WiFi-Manager – Verbindung aufbauen und bei Bedarf neu verbinden.
"""

import network
import utime


class WiFiManager:
    CONNECT_TIMEOUT = 20  # Sekunden

    def __init__(self, ssid: str, password: str):
        self._ssid     = ssid
        self._password = password
        self._wlan     = network.WLAN(network.STA_IF)

    def ensure_connected(self) -> bool:
        """Stellt sicher dass eine WiFi-Verbindung besteht.
        Gibt True zurück wenn verbunden, False bei Timeout."""
        if self._wlan.isconnected():
            return True

        print("WiFi: Verbinde mit", self._ssid)
        self._wlan.active(True)
        self._wlan.connect(self._ssid, self._password)

        deadline = utime.time() + self.CONNECT_TIMEOUT
        while not self._wlan.isconnected():
            if utime.time() > deadline:
                print("WiFi: Timeout – kein Verbindung hergestellt")
                return False
            utime.sleep(1)

        print("WiFi: Verbunden –", self._wlan.ifconfig()[0])
        return True

    def disconnect(self):
        self._wlan.disconnect()
