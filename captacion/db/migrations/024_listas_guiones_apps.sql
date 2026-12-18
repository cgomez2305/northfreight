-- 024_listas_guiones_apps: experiencia del agente, guiones del supervisor y apps de llamadas (fase BD, 2026-12-18).
--  1) users.role admite 'supervisor' (Jhonatan): prospectos, agentes, asignación y guiones; sin configuración, leads ni exportaciones.
--  2) prospect_lists: listas de llamada guardadas (filtros de Prospects), propias de un usuario o compartidas con todos los agentes.
--  3) prospect_scripts / prospect_script_versions: guiones publicados para todos, para agentes concretos o para una lista; cada publicación es una versión.
--     El «Guion general» sigue en el ajuste prospects.script (fase AU) y es el que se usa si ningún guion publicado aplica.
--  4) dialer_calls: llamadas que una app externa (RingCentral, Aircall, Dialpad, JustCall, OpenPhone o genérica) informa por webhook.

ALTER TABLE users MODIFY role ENUM('admin','viewer','caller','supervisor') NOT NULL DEFAULT 'admin';

CREATE TABLE prospect_lists (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  filters JSON NOT NULL,
  owner_id BIGINT UNSIGNED NOT NULL,
  shared TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_plists_owner (owner_id, deleted_at),
  KEY idx_plists_shared (shared, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prospect_scripts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  body_en TEXT NOT NULL,
  body_es TEXT NOT NULL,
  lang_first CHAR(2) NOT NULL DEFAULT 'en',
  audience VARCHAR(10) NOT NULL DEFAULT 'callers',
  callers JSON NULL,
  list_id BIGINT UNSIGNED NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  version INT UNSIGNED NOT NULL DEFAULT 0,
  published_at DATETIME NULL,
  published_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_pscripts_status (status, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prospect_script_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  script_id BIGINT UNSIGNED NOT NULL,
  version INT UNSIGNED NOT NULL,
  body_en TEXT NOT NULL,
  body_es TEXT NOT NULL,
  published_by BIGINT UNSIGNED NULL,
  published_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_psv (script_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dialer_calls (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(20) NOT NULL,
  external_id VARCHAR(120) NOT NULL,
  prospect_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  direction VARCHAR(10) NULL,
  phone_last4 CHAR(4) NULL,
  duration INT UNSIGNED NULL,
  answered TINYINT(1) NULL,
  started_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dialer_ext (provider, external_id),
  KEY idx_dialer_prospect (prospect_id, created_at),
  KEY idx_dialer_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
