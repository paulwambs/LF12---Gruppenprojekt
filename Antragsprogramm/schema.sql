-- Datenbank + Tabellen für das Antragsprogramm Unterrichtsorganisation
CREATE DATABASE IF NOT EXISTS antragsprogramm
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE antragsprogramm;

-- Abteilungen (zur Routung an den zuständigen Abteilungsleiter)
CREATE TABLE IF NOT EXISTS abteilung (
  id   INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE   -- eindeutig (Sortierung ignoriert Groß-/Kleinschreibung)
) ENGINE=InnoDB;

-- Benutzer inkl. Rolle
CREATE TABLE IF NOT EXISTS users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(60)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nachname      VARCHAR(60)  NOT NULL DEFAULT '',
  vorname       VARCHAR(60)  NOT NULL DEFAULT '',
  -- Anzeigename "Nachname, Vorname" wird automatisch gebildet (nie direkt schreiben)
  display_name  VARCHAR(125) AS (IF(vorname = '', nachname, CONCAT(nachname, ', ', vorname))) STORED,
  amtsbezeichnung VARCHAR(60) NULL,            -- z.B. StR, OStR (wird im Antrag vorausgefüllt)
  email        VARCHAR(255) NULL UNIQUE,      -- optional, z.B. aus Untis
  untis_user_id INT NULL UNIQUE,               -- Benutzer-ID in WebUntis (Empfänger für Mitteilungen)
  role          ENUM('LK','AL','StSL','SL','Admin') NOT NULL,
  ist_root      TINYINT(1) NOT NULL DEFAULT 0,  -- Root-Admin: immer Admin, für andere Admins unantastbar
  aktiv         TINYINT(1) NOT NULL DEFAULT 1,  -- 0 = gesperrt (keine Anmeldung, Anträge bleiben erhalten)
  abteilung_id  INT NULL,
  abwesend_bis  DATE NULL,                     -- StSL/SL: abwesend bis einschließlich (Vertretung greift)
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_user_abteilung FOREIGN KEY (abteilung_id)
    REFERENCES abteilung(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Anträge
CREATE TABLE IF NOT EXISTS antraege (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  antragsnummer   VARCHAR(20)  NOT NULL UNIQUE,
  antragsteller_id INT         NOT NULL,
  abteilung_id    INT NULL,
  anlass          VARCHAR(40) NOT NULL,        -- Schlüssel aus ANLASS_LABELS in anlaesse.php
  daten           LONGTEXT NOT NULL,           -- JSON je Formular-Abschnitt (kopf, abwesenheit, tausch, …)
  ablauf          VARCHAR(30) NOT NULL,        -- Stufen dieses Antrags, z.B. "AL,StSL,SL" (je nach Antragsteller)
  status          ENUM('offen','genehmigt','abgelehnt') NOT NULL DEFAULT 'offen',
  stufe           ENUM('AL','StSL','SL') NULL, -- wer als Nächstes handeln muss (NULL = abgeschlossen)
  untis_eingetragen     TINYINT(1) NOT NULL DEFAULT 0, -- Kästchen "Untis" im Formular (StSL/SL)
  untis_eingetragen_von INT NULL,
  untis_eingetragen_am  DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_antrag_user FOREIGN KEY (antragsteller_id)
    REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_antrag_abteilung FOREIGN KEY (abteilung_id)
    REFERENCES abteilung(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Bearbeitungs-/Log-Einträge (jede relevante Aktion)
CREATE TABLE IF NOT EXISTS antrag_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  antrag_id  INT NOT NULL,
  user_id    INT NULL,
  aktion     ENUM('erstellt','abgezeichnet','genehmigt','abgelehnt','untis') NOT NULL,
  stufe      ENUM('AL','StSL','SL') NULL,      -- auf welcher Stufe gehandelt wurde
  in_vertretung TINYINT(1) NOT NULL DEFAULT 0, -- 1 = in Vertretung (StSL <-> SL)
  kommentar  VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_log_antrag FOREIGN KEY (antrag_id)
    REFERENCES antraege(id) ON DELETE CASCADE,
  CONSTRAINT fk_log_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Untis-Benachrichtigungen (Versandprotokoll, ohne Zugangsdaten/Token)
CREATE TABLE IF NOT EXISTS benachrichtigung (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  antrag_id     INT NOT NULL,
  anlass        VARCHAR(40)  NOT NULL,           -- erstellt, weitergeleitet, genehmigt, abgelehnt
  empfaenger    VARCHAR(255) NOT NULL,           -- eigentliche Empfänger (Namen)
  untis_ids     VARCHAR(255) NULL,               -- tatsächlich angeschriebene WebUntis-IDs
  testmodus     TINYINT(1)   NOT NULL DEFAULT 0,
  status        ENUM('gesendet','fehler','uebersprungen') NOT NULL,
  meldung       VARCHAR(500) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_benachr_antrag FOREIGN KEY (antrag_id)
    REFERENCES antraege(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- PDF-Anhänge zu Anträgen (Datei liegt in uploads/, Abruf nur über anhang.php)
CREATE TABLE IF NOT EXISTS antrag_anhang (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  antrag_id      INT NOT NULL,
  dateiname      VARCHAR(255) NOT NULL UNIQUE,   -- einheitlicher Name, z.B. 14-30_2026-11-30_Mueller_Anna.pdf
  originalname   VARCHAR(255) NULL,              -- Name beim Hochladen (nur zur Info)
  groesse        INT NOT NULL,                   -- Bytes
  hochgeladen_von INT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_anhang_antrag FOREIGN KEY (antrag_id) REFERENCES antraege(id) ON DELETE CASCADE,
  CONSTRAINT fk_anhang_user FOREIGN KEY (hochgeladen_von) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Sicherheitsprotokoll der Nutzerverwaltung (inkl. abgewehrter Versuche am Root-Admin)
CREATE TABLE IF NOT EXISTS admin_log (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  admin_id     INT NULL,                       -- wer hat gehandelt
  aktion       VARCHAR(40) NOT NULL,           -- angelegt, geaendert, passwort, gesperrt, entsperrt, geloescht, …
  ziel_user_id INT NULL,                       -- welches Konto
  ziel_name    VARCHAR(125) NULL,              -- Name des Kontos (bleibt auch nach dem Löschen lesbar)
  details      VARCHAR(500) NULL,
  blockiert    TINYINT(1) NOT NULL DEFAULT 0,  -- 1 = abgewehrter Versuch (Warnung wurde ausgelöst)
  ip           VARCHAR(45) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_adminlog_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_adminlog_ziel  FOREIGN KEY (ziel_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
