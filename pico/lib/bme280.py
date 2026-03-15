"""
BME280 – Temperatur & Luftdruck (MicroPython, I²C)
Unterstützt BME280 und BMP280 (ohne Feuchtigkeit).
"""

import ustruct
import utime

# Register-Adressen
_REG_ID       = 0xD0
_REG_RESET    = 0xE0
_REG_CTRL_HUM = 0xF2
_REG_STATUS   = 0xF3
_REG_CTRL     = 0xF4
_REG_CONFIG   = 0xF5
_REG_DATA     = 0xF7
_REG_CAL1     = 0x88
_REG_CAL2     = 0xA1
_REG_CAL3     = 0xE1

_CHIP_ID_BME280 = 0x60
_CHIP_ID_BMP280 = 0x58


class BME280:
    def __init__(self, i2c, address: int = 0x76):
        self._i2c  = i2c
        self._addr = address
        self._has_humidity = False

        chip_id = self._read_byte(_REG_ID)
        if chip_id not in (_CHIP_ID_BME280, _CHIP_ID_BMP280):
            raise RuntimeError(f"BME280 not found at 0x{address:02x} (chip_id=0x{chip_id:02x})")

        self._has_humidity = (chip_id == _CHIP_ID_BME280)
        self._load_calibration()

        # Oversampling: Temp x2, Druck x16, Feuchte x1; Normal-Modus
        if self._has_humidity:
            self._write(_REG_CTRL_HUM, 0x01)
        self._write(_REG_CTRL,   0xB7)  # osrs_t=x2, osrs_p=x16, mode=normal
        self._write(_REG_CONFIG, 0xA0)  # t_sb=1000ms, filter=x16

    # ------------------------------------------------------------------
    # Öffentliche API
    # ------------------------------------------------------------------

    def read(self) -> dict:
        """Gibt {'temperature': float °C, 'pressure': float hPa} zurück."""
        data    = self._read_bytes(_REG_DATA, 8)
        raw_p   = (data[0] << 12) | (data[1] << 4) | (data[2] >> 4)
        raw_t   = (data[3] << 12) | (data[4] << 4) | (data[5] >> 4)

        t_fine = self._compensate_t_fine(raw_t)
        temp   = t_fine / 5120.0
        pres   = self._compensate_pressure(raw_p, t_fine)

        result = {
            'temperature': round(temp, 2),
            'pressure':    round(pres, 2),
        }

        if self._has_humidity:
            raw_h = (data[6] << 8) | data[7]
            result['humidity'] = round(self._compensate_humidity(raw_h, t_fine), 2)

        return result

    # ------------------------------------------------------------------
    # Interne Berechnung (Datenblatt-Formel)
    # ------------------------------------------------------------------

    def _compensate_t_fine(self, raw_t: int) -> int:
        c  = self._cal
        v1 = (raw_t / 16384.0 - c['T1'] / 1024.0) * c['T2']
        v2 = (raw_t / 131072.0 - c['T1'] / 8192.0) ** 2 * c['T3']
        return int(v1 + v2)

    def _compensate_pressure(self, raw_p: int, t_fine: int) -> float:
        c  = self._cal
        v1 = t_fine / 2.0 - 64000.0
        v2 = v1 * v1 * c['P6'] / 32768.0 + v1 * c['P5'] * 2.0
        v2 = v2 / 4.0 + c['P4'] * 65536.0
        v1 = (c['P3'] * v1 * v1 / 524288.0 + c['P2'] * v1) / 524288.0
        v1 = (1.0 + v1 / 32768.0) * c['P1']
        if v1 == 0:
            return 0.0
        p  = 1048576.0 - raw_p
        p  = (p - v2 / 4096.0) * 6250.0 / v1
        v1 = c['P9'] * p * p / 2147483648.0
        v2 = p * c['P8'] / 32768.0
        return (p + (v1 + v2 + c['P7']) / 16.0) / 100.0  # hPa

    def _compensate_humidity(self, raw_h: int, t_fine: int) -> float:
        c = self._cal
        h = t_fine - 76800.0
        if h == 0:
            return 0.0
        h = (raw_h - (c['H4'] * 64.0 + c['H5'] / 16384.0 * h)) * \
            (c['H2'] / 65536.0 * (1.0 + c['H6'] / 67108864.0 * h *
             (1.0 + c['H3'] / 67108864.0 * h)))
        h = h * (1.0 - c['H1'] * h / 524288.0)
        return max(0.0, min(100.0, h))

    # ------------------------------------------------------------------
    # Kalibrierung einlesen
    # ------------------------------------------------------------------

    def _load_calibration(self):
        c1 = self._read_bytes(_REG_CAL1, 24)
        vals = ustruct.unpack('<HhhHhhhhhhhh', bytes(c1))

        self._cal = {
            'T1': vals[0], 'T2': vals[1],  'T3': vals[2],
            'P1': vals[3], 'P2': vals[4],  'P3': vals[5],
            'P4': vals[6], 'P5': vals[7],  'P6': vals[8],
            'P7': vals[9], 'P8': vals[10], 'P9': vals[11],
        }

        if self._has_humidity:
            self._cal['H1'] = self._read_byte(_REG_CAL2)
            c3 = self._read_bytes(_REG_CAL3, 7)
            self._cal['H2'] = ustruct.unpack('<h', bytes(c3[0:2]))[0]
            self._cal['H3'] = c3[2]
            self._cal['H4'] = (c3[3] << 4) | (c3[4] & 0x0F)
            self._cal['H5'] = (c3[5] << 4) | (c3[4] >> 4)
            self._cal['H6'] = ustruct.unpack('b', bytes([c3[6]]))[0]

    # ------------------------------------------------------------------
    # I²C-Helfer
    # ------------------------------------------------------------------

    def _write(self, reg: int, value: int):
        self._i2c.writeto_mem(self._addr, reg, bytes([value]))

    def _read_byte(self, reg: int) -> int:
        return self._i2c.readfrom_mem(self._addr, reg, 1)[0]

    def _read_bytes(self, reg: int, length: int) -> bytes:
        return self._i2c.readfrom_mem(self._addr, reg, length)
