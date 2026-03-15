-- WetterApp – Datenbankschema
-- MariaDB 10.3+
-- Zeichensatz: utf8mb4

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- ---------------------------------------------------------------------------
-- stations
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stations` (
    `id`          INT            NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(100)   NOT NULL,
    `description` TEXT,
    `location`    VARCHAR(255),
    `latitude`    DECIMAL(9,6),
    `longitude`   DECIMAL(9,6),
    `altitude_m`  DECIMAL(6,1),
    `api_key`     VARCHAR(64)    NOT NULL,
    `is_active`   TINYINT(1)     NOT NULL DEFAULT 1,
    `created_at`  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stations_api_key` (`api_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- station_settings  (Key-Value pro Station)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `station_settings` (
    `id`            INT           NOT NULL AUTO_INCREMENT,
    `station_id`    INT           NOT NULL,
    `setting_key`   VARCHAR(100)  NOT NULL,
    `setting_value` TEXT,
    `updated_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                  ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_station_settings` (`station_id`, `setting_key`),
    CONSTRAINT `fk_station_settings_station`
        FOREIGN KEY (`station_id`) REFERENCES `stations` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- sensor_types  (Lookup)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sensor_types` (
    `id`         INT            NOT NULL AUTO_INCREMENT,
    `slug`       VARCHAR(50)    NOT NULL,
    `label`      VARCHAR(100)   NOT NULL,
    `unit`       VARCHAR(20)    NOT NULL,
    -- absolute: Momentanwert (Temp, Druck …) → Aggregation: avg/min/max
    -- cumulative: Summenwert (Regen, Energie …) → Aggregation: Summe
    `value_type` ENUM('absolute','cumulative') NOT NULL DEFAULT 'absolute',
    `value_min`  DECIMAL(10,4),
    `value_max`  DECIMAL(10,4),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sensor_types_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- sensors
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sensors` (
    `id`              INT          NOT NULL AUTO_INCREMENT,
    `station_id`      INT          NOT NULL,
    `sensor_type_id`  INT          NOT NULL,
    `name`            VARCHAR(100) NOT NULL,
    `model`           VARCHAR(100),
    -- delta:   Gerät meldet Wert pro Intervall  (nur bei cumulative relevant)
    -- counter: Gerät meldet kumulierten Zählerstand; API berechnet Deltas
    `reporting_type`  ENUM('delta','counter') NOT NULL DEFAULT 'delta',
    `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sensors_station_type` (`station_id`, `sensor_type_id`),
    CONSTRAINT `fk_sensors_station`
        FOREIGN KEY (`station_id`) REFERENCES `stations` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_sensors_type`
        FOREIGN KEY (`sensor_type_id`) REFERENCES `sensor_types` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- api_keys  (read / admin Keys; Device-Keys sind in stations.api_key)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `api_keys` (
    `id`         INT           NOT NULL AUTO_INCREMENT,
    `api_key`    VARCHAR(64)   NOT NULL,
    `role`       ENUM('read','admin') NOT NULL,
    `name`       VARCHAR(100)  NOT NULL,
    `is_active`  TINYINT(1)    NOT NULL DEFAULT 1,
    `created_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_api_keys_key` (`api_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- measurements  (Rohdaten – wächst schnell)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `measurements` (
    `id`          BIGINT        NOT NULL AUTO_INCREMENT,
    `sensor_id`   INT           NOT NULL,
    `value`       DECIMAL(10,4) NOT NULL,
    `recorded_at` DATETIME      NOT NULL,
    `received_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_measurements_sensor_time` (`sensor_id`, `recorded_at` DESC),
    CONSTRAINT `fk_measurements_sensor`
        FOREIGN KEY (`sensor_id`) REFERENCES `sensors` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- measurements_consolidated  (stündlich / täglich / monatlich)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `measurements_consolidated` (
    `id`              BIGINT        NOT NULL AUTO_INCREMENT,
    `sensor_id`       INT           NOT NULL,
    `period`          ENUM('15min','hour','day','month') NOT NULL,
    `period_start`    DATETIME      NOT NULL,
    -- Für absolute sensor_types: avg/min/max befüllt
    `avg_value`       DECIMAL(10,4),
    `min_value`       DECIMAL(10,4),
    `max_value`       DECIMAL(10,4),
    -- Für cumulative sensor_types: sum_value befüllt
    `sum_value`       DECIMAL(10,4),
    `sample_count`    INT           NOT NULL DEFAULT 0,
    `consolidated_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                    ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_consolidated` (`sensor_id`, `period`, `period_start`),
    CONSTRAINT `fk_consolidated_sensor`
        FOREIGN KEY (`sensor_id`) REFERENCES `sensors` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET foreign_key_checks = 1;
