"""
Regensensor – WS1080 Tipping-Bucket-Regenmengemesser.
Jedes Kippen = 1 GPIO-Puls (falling edge) = konfigurierbare mm pro Kipp.

Der Zähler wird nach dem Auslesen zurückgesetzt, sodass
die gemeldeten Werte immer das Delta seit der letzten Messung sind.
"""

from machine import Pin
import micropython


class RainSensor:
    def __init__(self, pin: int, mm_per_tip: float = 0.3):
        """
        :param pin:        GPIO-Pinnummer (BCM)
        :param mm_per_tip: Niederschlagsmenge pro Kippvorgang in mm.
                           WS1080: 0,3 mm; andere Geber ggf. abweichend.
        """
        self._count      = 0
        self._mm_per_tip = mm_per_tip
        self._pin        = Pin(pin, Pin.IN, Pin.PULL_UP)
        # IRQ im Hard-IRQ-Safe-Modus registrieren
        self._pin.irq(trigger=Pin.IRQ_FALLING, handler=self._on_tip)

    @micropython.native
    def _on_tip(self, pin):
        self._count += 1

    def read_and_reset(self) -> float:
        """Gibt die Niederschlagsmenge (mm) seit dem letzten Aufruf zurück
        und setzt den Zähler auf 0 zurück."""
        # Interrupt kurz deaktivieren um Race-Conditions zu vermeiden
        self._pin.irq(handler=None)
        count       = self._count
        self._count = 0
        self._pin.irq(trigger=Pin.IRQ_FALLING, handler=self._on_tip)
        return round(count * self._mm_per_tip, 1)
