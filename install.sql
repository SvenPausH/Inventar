-- ============================================================
--  Haushalts-Inventar – Datenbankschema
--  Alternativ zu install.php: direkt in MySQL importieren
--  mysql -u root -p < install.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS `inventar`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `inventar`;

CREATE TABLE IF NOT EXISTS `raeume` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `etage`       VARCHAR(50)  NOT NULL DEFAULT '',
    `bezeichnung` VARCHAR(150) NOT NULL,
    `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `geraete` (
    `id`                   INT AUTO_INCREMENT PRIMARY KEY,
    `inventarnummer`       VARCHAR(80)  NOT NULL UNIQUE,
    `paperless_asn`        VARCHAR(80)  DEFAULT NULL,
    `belegnummer`          VARCHAR(80)  DEFAULT NULL,
    `bezeichnung`          VARCHAR(255) NOT NULL,
    `geraetetyp`           VARCHAR(100) DEFAULT NULL,
    `kaufdatum`            DATE         DEFAULT NULL,
    `garantiezeit_monate`  SMALLINT     DEFAULT 0,
    `verkaeufer`           VARCHAR(255) DEFAULT NULL,
    `mac_adresse`          VARCHAR(20)  DEFAULT NULL,
    `ip_adresse`           VARCHAR(50)  DEFAULT '0.0.0.0',
    `seriennummer`         VARCHAR(100) DEFAULT NULL,
    `ausgemustert_am`      DATE         DEFAULT NULL,
    `defekt`               TINYINT(1)   NOT NULL DEFAULT 0,
    `bemerkung`            TEXT         DEFAULT NULL,
    `created_at`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `geraete_historie` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `geraete_id`  INT NOT NULL,
    `datum`       DATETIME NOT NULL,
    `information` TEXT NOT NULL,
    `erstellt_am` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`geraete_id`) REFERENCES `geraete`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `geraete_raum_historie` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `raum_id`     INT DEFAULT NULL,
    `geraete_id`  INT NOT NULL,
    `datum_von`   DATETIME NOT NULL,
    `datum_bis`   DATETIME DEFAULT NULL,
    FOREIGN KEY (`raum_id`)    REFERENCES `raeume`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`geraete_id`) REFERENCES `geraete`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT AUTO_INCREMENT PRIMARY KEY,
    `username`      VARCHAR(80)  NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `display_name`  VARCHAR(150) DEFAULT NULL,
    `email`         VARCHAR(255) DEFAULT NULL,
    `role`          ENUM('admin','user') NOT NULL DEFAULT 'user',
    `active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `last_login`    DATETIME     DEFAULT NULL,
    `created_at`    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    `oidc_sub`      VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Standard-Admin (Passwort: admin) – bitte nach erster Anmeldung ändern!
-- INSERT INTO `users` (username, password_hash, display_name, role) VALUES
--   ('admin', '$2y$12$...', 'Administrator', 'admin');
-- Hinweis: wird automatisch von der Anwendung beim ersten Start angelegt.

-- ── Beispieldaten (optional, auskommentieren zum Aktivieren) ──
-- INSERT INTO raeume (etage, bezeichnung) VALUES ('EG','Wohnzimmer'),('EG','Küche'),('EG','Flur'),('OG1','Schlafzimmer'),('OG1','Badezimmer'),('Keller','Hauswirtschaftsraum');
