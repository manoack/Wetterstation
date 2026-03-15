-- WetterApp – Seed-Daten
-- Ausführen nach schema.sql

INSERT INTO `sensor_types` (`slug`, `label`, `unit`, `value_type`, `value_min`, `value_max`) VALUES
-- Absolutwerte
('temperature',       'Temperatur',           '°C',   'absolute',   -50,     80),
('temperature_cpu',   'CPU-Temperatur',        '°C',   'absolute',   -20,    100),
('humidity',          'Luftfeuchtigkeit',     '%',    'absolute',     0,    100),
('pressure',          'Luftdruck',            'hPa',  'absolute',   870,   1085),
('wind_speed',        'Windgeschwindigkeit',  'km/h', 'absolute',     0,    250),
('wind_direction',    'Windrichtung',         '°',    'absolute',     0,    360),
('uv_index',          'UV-Index',             '',     'absolute',     0,     16),
('light',             'Helligkeit',           'lux',  'absolute',     0, 150000),
('co2',               'CO₂',                 'ppm',  'absolute',   300,  10000),
-- Summenwerte
('rainfall',          'Niederschlag',         'mm',   'cumulative',   0,   NULL),
('solar_yield',       'Solarertrag',          'kWh',  'cumulative',   0,   NULL),
('energy_consumption','Energieverbrauch',     'kWh',  'cumulative',   0,   NULL);
