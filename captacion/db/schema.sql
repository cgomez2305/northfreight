-- Esquema de referencia del mini-CRM (GENERADO por `php captacion/bin/migrate.php --schema`: concatena db/migrations/*.sql). La fuente de verdad son las migraciones.

-- ===== 001_core.sql =====
-- 001_core: modelo de datos del documento maestro (§13). utf8mb4, borrados logicos (deleted_at), JSON como tipo JSON
-- (en MariaDB 10.11 JSON es un alias de LONGTEXT con CHECK JSON_VALID; en MySQL 8 es nativo: el esquema carga igual en ambos).
-- Fechas en UTC. Sin DEFAULT en columnas JSON (MySQL 8 no los admite sin parentesis).

CREATE TABLE users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  totp_secret TEXT NULL,
  role ENUM('admin','viewer') NOT NULL DEFAULT 'admin',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  site_lead_id VARCHAR(40) NULL,
  profile ENUM('owner_operator','small_carrier','company_driver') NOT NULL,
  first_name VARCHAR(100) NOT NULL DEFAULT '',
  last_name VARCHAR(100) NOT NULL DEFAULT '',
  phone_e164 VARCHAR(20) NULL,
  phone_raw VARCHAR(40) NULL,
  email VARCHAR(190) NULL,
  state CHAR(2) NULL,
  city VARCHAR(100) NULL,
  language ENUM('en','es') NOT NULL DEFAULT 'en',
  cdl_class VARCHAR(10) NULL,
  cdl_type ENUM('standard','non_domiciled','unsure') NULL,
  english_level ENUM('yes','basic','no') NULL,
  years_experience SMALLINT UNSIGNED NULL,
  equipment_types JSON NULL,
  truck_count SMALLINT UNSIGNED NULL,
  authority_status VARCHAR(20) NULL,
  usdot VARCHAR(10) NULL,
  authority_age_months SMALLINT UNSIGNED NULL,
  endorsements JSON NULL,
  contact_pref VARCHAR(20) NULL,
  best_time VARCHAR(20) NULL,
  job_slug VARCHAR(80) NULL,
  score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  temperature ENUM('hot','warm','cold','disqualified') NOT NULL DEFAULT 'cold',
  score_breakdown JSON NULL,
  disqualified_reason VARCHAR(80) NULL,
  pipeline CHAR(1) NOT NULL DEFAULT 'A',
  stage VARCHAR(30) NOT NULL DEFAULT 'new',
  lost_reason VARCHAR(60) NULL,
  lost_at DATETIME NULL,
  attempt SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  source VARCHAR(40) NOT NULL DEFAULT 'web',
  utm JSON NULL,
  landing_page VARCHAR(300) NULL,
  referrer VARCHAR(300) NULL,
  referral_code VARCHAR(40) NULL,
  fmcsa_data JSON NULL,
  fmcsa_checked_at DATETIME NULL,
  flags JSON NULL,
  first_contact_at DATETIME NULL,
  handed_off_at DATETIME NULL,
  handoff_status ENUM('pending','signed','rejected') NULL,
  signed_at DATETIME NULL,
  external_crm_id VARCHAR(60) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_leads_site_lead_id (site_lead_id),
  KEY idx_leads_phone (phone_e164),
  KEY idx_leads_email (email),
  KEY idx_leads_stage_temp (stage, temperature),
  KEY idx_leads_source_created (source, created_at),
  KEY idx_leads_usdot (usdot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lead_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL,
  payload JSON NULL,
  user_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_events_lead (lead_id, created_at),
  CONSTRAINT fk_events_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE consents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  channel VARCHAR(20) NOT NULL,
  consent_text TEXT NOT NULL,
  consent_version VARCHAR(20) NULL,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  granted_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  revoked_via VARCHAR(30) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_consents_lead_channel (lead_id, channel),
  CONSTRAINT fk_consents_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prospects_fmcsa (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usdot VARCHAR(10) NOT NULL,
  legal_name VARCHAR(190) NULL,
  dba VARCHAR(190) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(190) NULL,
  state CHAR(2) NULL,
  authority_granted_at DATE NULL,
  fleet_size SMALLINT UNSIGNED NULL,
  cargo JSON NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'to_call',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_call_at DATETIME NULL,
  converted_lead_id BIGINT UNSIGNED NULL,
  do_not_call TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_prospects_usdot (usdot),
  KEY idx_prospects_status_call (status, last_call_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(190) NOT NULL,
  lead_id BIGINT UNSIGNED NULL,
  prospect_id BIGINT UNSIGNED NULL,
  due_at DATETIME NULL,
  priority TINYINT UNSIGNED NOT NULL DEFAULT 2,
  done_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_tasks_due (done_at, due_at),
  CONSTRAINT fk_tasks_lead FOREIGN KEY (lead_id) REFERENCES leads (id),
  CONSTRAINT fk_tasks_prospect FOREIGN KEY (prospect_id) REFERENCES prospects_fmcsa (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NULL,
  calcom_id VARCHAR(60) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'booked',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_appointments_lead (lead_id, starts_at),
  CONSTRAINT fk_appointments_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('whatsapp','email','sms','call') NOT NULL,
  direction ENUM('in','out') NOT NULL,
  body TEXT NULL,
  template_key VARCHAR(60) NULL,
  provider_id VARCHAR(80) NULL,
  status VARCHAR(20) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_messages_lead (lead_id, created_at),
  CONSTRAINT fk_messages_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sequence_enrollments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  sequence_key VARCHAR(60) NOT NULL,
  step SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  next_run_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sequences_due (status, next_run_at),
  CONSTRAINT fk_sequences_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE referral_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_name VARCHAR(120) NOT NULL,
  owner_lead_id BIGINT UNSIGNED NULL,
  code VARCHAR(40) NOT NULL,
  bonus_amount DECIMAL(10,2) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_referral_code (code),
  CONSTRAINT fk_refcodes_lead FOREIGN KEY (owner_lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE referrals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  referral_code_id BIGINT UNSIGNED NOT NULL,
  lead_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'new',
  bonus_status VARCHAR(20) NOT NULL DEFAULT 'none',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_referrals_code FOREIGN KEY (referral_code_id) REFERENCES referral_codes (id),
  CONSTRAINT fk_referrals_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_postings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  description_html MEDIUMTEXT NULL,
  employment_type VARCHAR(30) NULL,
  location VARCHAR(120) NULL,
  pay_min DECIMAL(10,2) NULL,
  pay_max DECIMAL(10,2) NULL,
  pay_unit VARCHAR(20) NULL,
  requirements JSON NULL,
  valid_through DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_job_postings_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE channel_costs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source VARCHAR(40) NOT NULL,
  period CHAR(7) NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_channel_costs (source, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  `key` VARCHAR(100) NOT NULL,
  value JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cola de trabajos (§3). status: pending -> running -> done | pending (reintento) | failed. 'parked' = registrado y NO ejecutado (p. ej. sms_backup_alert, pendiente de Q4).
-- dedupe_key UNIQUE evita encolar dos veces la misma accion (p. ej. 'telegram_alert:42').
CREATE TABLE jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  type VARCHAR(40) NOT NULL,
  payload JSON NULL,
  status ENUM('pending','running','done','failed','parked') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  run_at DATETIME NOT NULL,
  dedupe_key VARCHAR(120) NULL,
  last_error VARCHAR(500) NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_jobs_dedupe (dedupe_key),
  KEY idx_jobs_status_run (status, run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40) NULL,
  entity_id VARCHAR(40) NULL,
  changes JSON NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_activity_created (created_at),
  KEY idx_activity_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 002_auth.sql =====
-- 002_auth: 2FA TOTP (secreto cifrado con sodium y APP_KEY), codigos de recuperacion (solo hash) y registro de intentos de login.

ALTER TABLE users
  ADD COLUMN totp_confirmed_at DATETIME NULL AFTER totp_secret,
  ADD COLUMN totp_last_step BIGINT NULL AFTER totp_confirmed_at,
  ADD COLUMN password_algo VARCHAR(20) NULL AFTER password_hash;

CREATE TABLE recovery_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recovery_user_hash (user_id, code_hash),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: password | totp | setup. Solo cuentan los fallos (success = 0) para el limite de 5 intentos cada 15 minutos por IP y por correo.
CREATE TABLE login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'password',
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_attempts_ip (ip, created_at),
  KEY idx_attempts_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 003_settings_seed.sql =====
-- 003_settings_seed: pesos y umbrales de puntuacion (documento maestro §6) y ajustes PROVISIONALES hasta que NorthStar confirme.
-- Se editan desde Configuracion (fase Q2) sin tocar codigo. Los valores de abajo deben coincidir con Captacion\Services\Scoring::DEFAULTS (lo comprueba tests/run.php).
-- Tramos: {"lt": N, "points": P} = "menor que N"; "lt": null = el resto.

INSERT INTO settings (`key`, value) VALUES ('scoring.owner', '{"cdl_standard":20,"english_yes":15,"english_basic":5,"fmcsa_authority_active":15,"fmcsa_insured":10,"authority_age":[{"lt":6,"points":5},{"lt":24,"points":10},{"lt":null,"points":10}],"dispatched_equipment":10,"trucks":[{"lt":2,"points":5},{"lt":6,"points":10},{"lt":null,"points":15}],"experience_min_years":2,"experience":5,"referral":5,"complete":5,"complete_fields":["name","phone","email","state","language","truck_count","equipment_types","years_experience","authority_status","cdl_type","english_level"]}');

INSERT INTO settings (`key`, value) VALUES ('scoring.driver', '{"cdl_a_standard":25,"english_yes":15,"english_basic":5,"experience":[{"lt":1,"points":0},{"lt":3,"points":10},{"lt":null,"points":20}],"hiring_state":15,"endorsement":5,"referral":10,"complete":5,"complete_fields":["name","phone","email","state","language","years_experience","cdl_type","english_level"]}');

INSERT INTO settings (`key`, value) VALUES ('scoring.temperature', '{"hot_min":70,"warm_min":40}');

-- PROVISIONAL (documento maestro §6, [CONFIRMAR CON CLIENTE]): equipos que NorthStar despacha. Sembrado con los 6 equipos del §4.
INSERT INTO settings (`key`, value) VALUES ('dispatched_equipment', '["dry-van","reefer","flatbed","box-truck","hotshot","power-only"]');

-- PROVISIONAL: estados donde NorthStar contrata company drivers (lista vacia = nadie recibe los +15 hasta que el cliente la confirme).
INSERT INTO settings (`key`, value) VALUES ('hiring_states', '[]');

-- PROVISIONAL: experiencia minima (anos) de un company driver; por debajo se marca la bandera below_min_experience (no descarta).
INSERT INTO settings (`key`, value) VALUES ('driver_min_years', '1');

INSERT INTO settings (`key`, value) VALUES ('provisional', '["dispatched_equipment","hiring_states","driver_min_years","scoring.driver.experience"]');

-- ===== 004_panel.sql =====
-- 004_panel: tablas y columnas del panel Q2a (notas, avisos leidos, llamadas manuales, indices de bandeja y dashboard).

CREATE TABLE lead_notes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_notes_lead (lead_id, deleted_at, created_at),
  CONSTRAINT fk_notes_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos de la campana marcados como leidos por usuario. notif_key lleva el estado (p. ej. 'failed_jobs:3'): si el estado cambia, el aviso vuelve a salir.
CREATE TABLE notification_reads (
  user_id BIGINT UNSIGNED NOT NULL,
  notif_key VARCHAR(120) NOT NULL,
  read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, notif_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE messages ADD COLUMN duration_sec SMALLINT UNSIGNED NULL AFTER status;
ALTER TABLE messages ADD COLUMN user_id BIGINT UNSIGNED NULL AFTER duration_sec;

-- 'cancelled': job anulado a mano o por una accion (p. ej. la segunda alerta A3 cuando el lead ya fue contactado)
ALTER TABLE jobs MODIFY COLUMN status ENUM('pending','running','done','failed','parked','cancelled') NOT NULL DEFAULT 'pending';

ALTER TABLE tasks ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER priority;
ALTER TABLE tasks ADD KEY idx_tasks_lead_done (lead_id, done_at);

ALTER TABLE leads ADD KEY idx_leads_created (deleted_at, created_at);
ALTER TABLE leads ADD KEY idx_leads_hot_contact (temperature, first_contact_at, deleted_at);
ALTER TABLE leads ADD KEY idx_leads_profile_created (profile, created_at);

-- ===== 005_pipeline_config.sql =====
-- 005_pipeline_config: fase Q2b (kanban, tareas, configuracion, registro de actividad y copias de seguridad).

-- Cuando el lead entro en su etapa actual (antiguedad en la etapa del kanban). NULL = se usa created_at.
ALTER TABLE leads ADD COLUMN stage_changed_at DATETIME NULL AFTER stage;
UPDATE leads l SET stage_changed_at = COALESCE((SELECT MAX(e.created_at) FROM lead_events e WHERE e.lead_id = l.id AND e.type IN ('stage_changed', 'reopened_manual', 'reopened')), l.created_at);
ALTER TABLE leads ADD KEY idx_leads_kanban (pipeline, stage, deleted_at, score);

-- Tareas abiertas por vencimiento (pestanas Hoy / Vencidas / Proximas) y citas por fecha.
ALTER TABLE tasks ADD KEY idx_tasks_open_due (deleted_at, done_at, due_at);
ALTER TABLE appointments ADD COLUMN title VARCHAR(190) NULL AFTER status;
ALTER TABLE appointments ADD KEY idx_appt_starts (deleted_at, starts_at);

-- Registro de actividad: agente resumido ("Chrome 130 · Windows"; nunca el user agent completo) e indice por usuario.
ALTER TABLE activity_log ADD COLUMN agent VARCHAR(80) NULL AFTER ip;
ALTER TABLE activity_log ADD KEY idx_activity_user (user_id, created_at);

-- Copias de seguridad de la base (volcado SQL comprimido hecho en PHP; ver Services/Backup.php).
CREATE TABLE backups (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  filename VARCHAR(120) NULL,
  status ENUM('running','ok','failed') NOT NULL DEFAULT 'running',
  trigger_type VARCHAR(10) NOT NULL DEFAULT 'cron',
  size_bytes BIGINT UNSIGNED NULL,
  sha256 CHAR(64) NULL,
  tables_count SMALLINT UNSIGNED NULL,
  rows_count BIGINT UNSIGNED NULL,
  error VARCHAR(500) NULL,
  created_by BIGINT UNSIGNED NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_backups_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 006_handoff.sql =====
-- 006_handoff: fase Q3-A. Entrega de leads a NorthStar (doc §11, A9): una fila por entrega (`handoffs`, version 1, 2… si se reenvia) y una por destino (`handoff_deliveries`).
-- confirm_status: NULL = esperando a NorthStar | signed | rejected | superseded (una entrega mas nueva la reemplazo; sus enlaces dejan de valer).
-- nonce + expires_at firman el enlace de confirmacion sin login (/c/{token}); el enlace se usa una sola vez (confirm_status deja de ser NULL).
CREATE TABLE handoffs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  attempt SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  reason VARCHAR(12) NOT NULL DEFAULT 'stage',
  created_by BIGINT UNSIGNED NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  nonce CHAR(32) NOT NULL,
  expires_at DATETIME NOT NULL,
  confirm_status VARCHAR(12) NULL,
  confirmed_at DATETIME NULL,
  confirmed_via VARCHAR(10) NULL,
  reject_reason VARCHAR(60) NULL,
  reject_note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_handoff_version (lead_id, attempt, version),
  KEY idx_handoff_open (confirm_status, created_at),
  CONSTRAINT fk_handoff_lead FOREIGN KEY (lead_id) REFERENCES leads (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- status: pending | retrying | sent | failed | skipped
CREATE TABLE handoff_deliveries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  handoff_id BIGINT UNSIGNED NOT NULL,
  target VARCHAR(20) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  http_code SMALLINT UNSIGNED NULL,
  error VARCHAR(300) NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_delivery_target (handoff_id, target),
  CONSTRAINT fk_delivery_handoff FOREIGN KEY (handoff_id) REFERENCES handoffs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 007_viewer_reports.sql =====
-- 007_viewer_reports: fase Q3-B/C/D. Invitaciones de un solo uso (rol viewer de NorthStar) e informes (instantanea de metricas semanal y mensual).
ALTER TABLE users ADD COLUMN invited_by BIGINT UNSIGNED NULL AFTER role;
ALTER TABLE users ADD COLUMN deactivated_at DATETIME NULL AFTER last_login_at;
-- Reportes (/reportes, informes): firmados por fecha de firma.
ALTER TABLE leads ADD KEY idx_leads_signed (deleted_at, signed_at);

-- Solo se guarda el hash del token (el enlace en claro se muestra una vez). Caduca a las 48 h y se usa una sola vez.
CREATE TABLE user_invites (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invite_hash (token_hash),
  KEY idx_invite_user (user_id, used_at),
  CONSTRAINT fk_invite_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: weekly | monthly. period: 'AAAA-Www' (semana ISO) o 'AAAA-MM'. ident: identificador legible (INF-2026-10). metrics: instantanea JSON (nunca se recalcula al abrirla).
-- actions: las tres acciones del mes siguiente (editables mientras status = draft). notified_at: aviso a Carlos; sent_at: correo con enlace a los destinatarios al publicar.
CREATE TABLE reports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind VARCHAR(10) NOT NULL,
  period VARCHAR(10) NOT NULL,
  ident VARCHAR(24) NOT NULL,
  metrics JSON NOT NULL,
  actions JSON NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  generated_by BIGINT UNSIGNED NULL,
  published_at DATETIME NULL,
  published_by BIGINT UNSIGNED NULL,
  notified_at DATETIME NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_report_period (kind, period),
  UNIQUE KEY uq_report_ident (ident),
  KEY idx_report_pub (kind, status, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 008_comms.sql =====
-- 008_comms: fase Q3-E. Plantillas de correo (EN/ES), inscripciones a secuencias (A6 tibios, A12 referidos) y registro de correos enviados.
-- tkey identifica la plantilla (a6_d1, a12_referral…); (tkey, lang) es unico. kind: system (viene de fabrica, se puede restaurar) | custom.
CREATE TABLE email_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tkey VARCHAR(60) NOT NULL,
  lang CHAR(2) NOT NULL DEFAULT 'en',
  name VARCHAR(120) NOT NULL,
  subject VARCHAR(190) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'custom',
  active TINYINT(1) NOT NULL DEFAULT 1,
  updated_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_template (tkey, lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- sequence_enrollments (001): step = indice del PROXIMO paso; status: active | paused | completed | stopped. blocks cuenta los intentos bloqueados (marcador sin resolver, tope de envios)
-- y entra en la clave del job para poder reintentar. Una inscripcion por lead y secuencia.
ALTER TABLE sequence_enrollments ADD COLUMN paused_reason VARCHAR(30) NULL AFTER status;
ALTER TABLE sequence_enrollments ADD COLUMN blocked_reason VARCHAR(120) NULL AFTER paused_reason;
ALTER TABLE sequence_enrollments ADD COLUMN blocks SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER blocked_reason;
ALTER TABLE sequence_enrollments ADD COLUMN started_by BIGINT UNSIGNED NULL AFTER blocks;
ALTER TABLE sequence_enrollments ADD COLUMN last_sent_at DATETIME NULL AFTER next_run_at;
ALTER TABLE sequence_enrollments ADD COLUMN completed_at DATETIME NULL AFTER last_sent_at;
ALTER TABLE sequence_enrollments ADD UNIQUE KEY uq_seq_lead (lead_id, sequence_key);

-- messages (001): los correos salientes de secuencias y de plantillas llevan asunto y la secuencia; status: sent | logged (sin SMTP) | failed.
ALTER TABLE messages ADD COLUMN subject VARCHAR(190) NULL AFTER template_key;
ALTER TABLE messages ADD COLUMN sequence_key VARCHAR(60) NULL AFTER subject;
ALTER TABLE messages ADD KEY idx_messages_out (channel, direction, created_at);

-- ===== 009_prospects_referrals_jobs.sql =====
-- 009_prospects_referrals_jobs: fase Q4a (prospectos FMCSA salientes, referidos y vacantes publicadas en el sitio).

-- ---------------------------------------------------------------------------------------------------------------------
-- Prospectos FMCSA (doc §7, A10). La tabla ya existia (usdot UNIQUE); se completa con lo que da el dataset publico.
-- status: to_call | no_answer | no_answer_closed | talked | interested | not_interested | dnc
-- ---------------------------------------------------------------------------------------------------------------------
ALTER TABLE prospects_fmcsa ADD COLUMN mc_number VARCHAR(20) NULL AFTER usdot;
ALTER TABLE prospects_fmcsa ADD COLUMN city VARCHAR(80) NULL AFTER state;
ALTER TABLE prospects_fmcsa ADD COLUMN drivers SMALLINT UNSIGNED NULL AFTER fleet_size;
ALTER TABLE prospects_fmcsa ADD COLUMN completeness TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER cargo;
ALTER TABLE prospects_fmcsa ADD COLUMN fmcsa_data JSON NULL AFTER completeness;
ALTER TABLE prospects_fmcsa ADD COLUMN source VARCHAR(30) NOT NULL DEFAULT 'socrata' AFTER fmcsa_data;
ALTER TABLE prospects_fmcsa ADD COLUMN listed_on DATE NULL AFTER source;
ALTER TABLE prospects_fmcsa ADD COLUMN next_call_at DATETIME NULL AFTER attempts;
ALTER TABLE prospects_fmcsa ADD COLUMN last_result VARCHAR(20) NULL AFTER last_call_at;
ALTER TABLE prospects_fmcsa ADD COLUMN closed_at DATETIME NULL AFTER do_not_call;
ALTER TABLE prospects_fmcsa ADD COLUMN dnc_at DATETIME NULL AFTER closed_at;
ALTER TABLE prospects_fmcsa ADD COLUMN converted_at DATETIME NULL AFTER converted_lead_id;
ALTER TABLE prospects_fmcsa ADD KEY idx_prospects_list (deleted_at, status, authority_granted_at);
ALTER TABLE prospects_fmcsa ADD KEY idx_prospects_listed (listed_on);
ALTER TABLE prospects_fmcsa ADD KEY idx_prospects_phone (phone);

-- Historial de intentos de llamada (un registro por resultado).
CREATE TABLE prospect_calls (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  prospect_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  result VARCHAR(20) NOT NULL,
  note VARCHAR(500) NULL,
  attempt_no TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_call_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pcalls_prospect (prospect_id, created_at),
  CONSTRAINT fk_pcalls_prospect FOREIGN KEY (prospect_id) REFERENCES prospects_fmcsa (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lista interna de «no llamar»: permanente. Un telefono aqui nunca vuelve a listarse aunque FMCSA entregue otro USDOT con el mismo numero.
CREATE TABLE dnc_numbers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  phone_e164 VARCHAR(20) NOT NULL,
  usdot VARCHAR(10) NULL,
  prospect_id BIGINT UNSIGNED NULL,
  reason VARCHAR(30) NOT NULL DEFAULT 'prospect',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dnc_phone (phone_e164)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------------------------------------------------
-- Referidos (doc §4, §9.7, A12). referrals.status: referred | qualified | signed. bonus_status: none | pending | approved | paid | cancelled.
-- ---------------------------------------------------------------------------------------------------------------------
ALTER TABLE referral_codes ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1 AFTER bonus_amount;
ALTER TABLE referral_codes ADD COLUMN note VARCHAR(255) NULL AFTER active;
ALTER TABLE referral_codes ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER note;

ALTER TABLE referrals MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'referred';
UPDATE referrals SET status = 'referred' WHERE status = 'new';
ALTER TABLE referrals ADD COLUMN qualified_at DATETIME NULL AFTER bonus_status;
ALTER TABLE referrals ADD COLUMN signed_at DATETIME NULL AFTER qualified_at;
ALTER TABLE referrals ADD COLUMN bonus_amount DECIMAL(10,2) NULL AFTER signed_at;
ALTER TABLE referrals ADD COLUMN bonus_approved_at DATETIME NULL AFTER bonus_amount;
ALTER TABLE referrals ADD COLUMN bonus_paid_at DATETIME NULL AFTER bonus_approved_at;
ALTER TABLE referrals ADD COLUMN bonus_note VARCHAR(255) NULL AFTER bonus_paid_at;
ALTER TABLE referrals ADD UNIQUE KEY uq_referrals_lead (lead_id);
ALTER TABLE referrals ADD KEY idx_referrals_code (referral_code_id, created_at);
ALTER TABLE referrals ADD KEY idx_referrals_bonus (bonus_status);

-- ---------------------------------------------------------------------------------------------------------------------
-- Vacantes (doc §9.8). Se publican al sitio como storage/jobs.json (ver Services\JobsPublisher). status: draft | active | paused | closed.
-- description_html e is_active se conservan del esquema original (is_active se mantiene igual a status = 'active'); el contenido nuevo es texto plano.
-- ---------------------------------------------------------------------------------------------------------------------
ALTER TABLE job_postings ADD COLUMN status VARCHAR(10) NOT NULL DEFAULT 'draft' AFTER slug;
ALTER TABLE job_postings ADD COLUMN posted_on DATE NULL AFTER status;
ALTER TABLE job_postings ADD COLUMN summary VARCHAR(500) NULL AFTER posted_on;
ALTER TABLE job_postings ADD COLUMN equipment VARCHAR(80) NULL AFTER summary;
ALTER TABLE job_postings ADD COLUMN responsibilities JSON NULL AFTER requirements;
ALTER TABLE job_postings ADD COLUMN benefits JSON NULL AFTER responsibilities;
ALTER TABLE job_postings ADD COLUMN city VARCHAR(80) NULL AFTER location;
ALTER TABLE job_postings ADD COLUMN region CHAR(2) NULL AFTER city;
ALTER TABLE job_postings ADD COLUMN postal VARCHAR(10) NULL AFTER region;
ALTER TABLE job_postings ADD COLUMN pay_currency CHAR(3) NULL AFTER pay_unit;
ALTER TABLE job_postings ADD COLUMN published_at DATETIME NULL AFTER valid_through;
ALTER TABLE job_postings ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER published_at;
ALTER TABLE job_postings ADD KEY idx_jobs_status (deleted_at, status);
UPDATE job_postings SET status = IF(is_active = 1, 'active', 'draft') WHERE status = 'draft';

-- A12 (pedido de referidos): la plantilla de fabrica incluye ahora el enlace personal {link_referido} (sin cifras de bono). Solo se actualizan las que nadie ha editado.
UPDATE email_templates SET body = 'Hi {nombre},\n\nIt has been a month since you started with NorthStar. Thanks for trusting us with your loads.\n\nIf you know another owner-operator or small fleet that could use a dispatch desk, you can share your personal link: {link_referido}\n\nOr just reply to this email with their name and phone number and we will reach out. No pressure, and only if you think it would help them.\n\nNorthStar Freight Solutions' WHERE tkey = 'a12_referral' AND lang = 'en' AND kind = 'system' AND updated_by IS NULL;
UPDATE email_templates SET body = 'Hola {nombre},\n\nHa pasado un mes desde que empezaste con NorthStar. Gracias por confiarnos tus cargas.\n\nSi conoces a otro owner-operator o flota pequeña que pueda usar una mesa de dispatch, puedes compartir tu enlace personal: {link_referido}\n\nO responde a este correo con su nombre y teléfono y los contactamos. Sin presión, y solo si crees que le ayudaría.\n\nNorthStar Freight Solutions' WHERE tkey = 'a12_referral' AND lang = 'es' AND kind = 'system' AND updated_by IS NULL;

-- ===== 010_channels.sql =====
-- 010_channels: fase Q4b. Canales externos (Meta Lead Ads, Cal.com, Twilio, n8n): registro de eventos entrantes para la idempotencia, citas de Cal.com,
-- ventana de 24 h de WhatsApp, seguimiento de los pasos por WhatsApp que envia n8n y recordatorios de citas.

-- Un evento entrante de un tercero = una fila (source, event_key). El UNIQUE hace imposible procesar dos veces el mismo evento (reintentos del emisor).
-- status: received | processed | ignored | error. event_at = instante del evento segun el emisor (sirve para ordenar eventos que llegan desordenados).
-- Sin datos personales: summary es una frase corta ("reserva creada", "STOP", "firma rechazada"), nunca el cuerpo del mensaje.
CREATE TABLE webhook_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source VARCHAR(20) NOT NULL,
  event_key VARCHAR(128) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'received',
  lead_id BIGINT UNSIGNED NULL,
  summary VARCHAR(190) NULL,
  event_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_webhook_event (source, event_key),
  KEY idx_webhook_created (source, created_at),
  KEY idx_webhook_lead (lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- appointments (001, 005): citas de Cal.com. calcom_id = uid de la reserva (UNIQUE); prev_calcom_id = uid de la reserva que esta reemplazo al reprogramar
-- (para que un "creada" tardio de la reserva vieja se reconozca como obsoleto). last_event_at ordena los eventos. status: booked | cancelled | completed.
ALTER TABLE appointments ADD COLUMN meeting_url VARCHAR(255) NULL AFTER title;
ALTER TABLE appointments ADD COLUMN tz VARCHAR(40) NULL AFTER meeting_url;
ALTER TABLE appointments ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'manual' AFTER tz;
ALTER TABLE appointments ADD COLUMN prev_calcom_id VARCHAR(60) NULL AFTER calcom_id;
ALTER TABLE appointments ADD COLUMN cancelled_at DATETIME NULL AFTER status;
ALTER TABLE appointments ADD COLUMN last_event_at DATETIME NULL AFTER cancelled_at;
ALTER TABLE appointments ADD COLUMN reschedules SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER last_event_at;
ALTER TABLE appointments ADD COLUMN wa_rem24_at DATETIME NULL AFTER reschedules;
ALTER TABLE appointments ADD COLUMN wa_rem1_at DATETIME NULL AFTER wa_rem24_at;
ALTER TABLE appointments ADD UNIQUE KEY uq_appt_calcom (calcom_id);
ALTER TABLE appointments ADD KEY idx_appt_prev (prev_calcom_id);

-- La tarea "Llamada con X" de una cita se enlaza para poder moverla o cancelarla.
ALTER TABLE tasks ADD COLUMN appointment_id BIGINT UNSIGNED NULL AFTER prospect_id;
ALTER TABLE tasks ADD KEY idx_tasks_appt (appointment_id);

-- Ventana de 24 h de WhatsApp: el ultimo mensaje entrante del lead (cualquier canal) y el ultimo de WhatsApp. NO es consentimiento de marketing.
ALTER TABLE leads ADD COLUMN last_inbound_at DATETIME NULL;
ALTER TABLE leads ADD COLUMN wa_last_inbound_at DATETIME NULL;

-- Paso de la secuencia por el que va el canal de WhatsApp (lo envia n8n, que lee GET /internal/sequences/due): independiente del paso de correo que envia el CRM.
ALTER TABLE sequence_enrollments ADD COLUMN wa_step SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER step;

-- Estado de entrega de SMS/WhatsApp (MessageSid de Twilio, wamid de WhatsApp).
ALTER TABLE messages ADD KEY idx_messages_provider (provider_id);

-- ===== 011_ux_prefs_views.sql =====
-- 011_ux_prefs_views: fase Q5a (experiencia del panel). Preferencias por usuario (tema, barra lateral, densidad, columnas de la lista, recientes de la paleta)
-- y vistas guardadas por usuario (filtros + orden de la bandeja y del tablero). Idempotente (CREATE TABLE IF NOT EXISTS).

-- Una fila por (usuario, clave). Las claves y valores validos los fija Services\Prefs (lista blanca); la base solo guarda texto corto.
CREATE TABLE IF NOT EXISTS user_prefs (
  user_id BIGINT UNSIGNED NOT NULL,
  pkey VARCHAR(30) NOT NULL,
  pvalue VARCHAR(500) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, pkey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vistas guardadas: privadas de cada usuario (las del sistema viven en codigo, Services\SavedViews::SYSTEM). filters = lista blanca de LeadQuery (JSON);
-- sort/dir/pipeline opcionales; pinned = aparece en la barra lateral bajo «Vistas»; position ordena las fijadas. Borrado logico.
CREATE TABLE IF NOT EXISTS saved_views (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,
  filters JSON NOT NULL,
  sort VARCHAR(10) NULL,
  dir CHAR(4) NULL,
  pipeline CHAR(1) NULL,
  pinned TINYINT(1) NOT NULL DEFAULT 0,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_views_user (user_id, deleted_at, pinned, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Las preferencias y vistas de un usuario no tienen sentido sin el: se purgan al borrar la cuenta (users usa borrado logico, asi que esto es solo por limpieza manual).

-- ===== 012_rules.sql =====
-- 012_rules: fase Q5b (editor de reglas CUANDO / ENTONCES / EXCEPTO con vista previa, simulacion y versiones). Idempotente (CREATE TABLE IF NOT EXISTS).
-- Las reglas AJUSTAN la puntuacion base del documento (§6) o disparan acciones; sin ninguna version publicada el motor se comporta exactamente como antes.

-- Conjuntos de reglas. kind decide que acciones admite (Services\Rules::KINDS): scoring (puntos y temperatura minima), alerts (Telegram), routing_tasks (tareas, etiquetas, cola de revision).
CREATE TABLE IF NOT EXISTS rule_sets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind ENUM('scoring','alerts','routing_tasks') NOT NULL,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(300) NOT NULL DEFAULT '',
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_rule_sets_kind (deleted_at, kind, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versiones de un conjunto. `rules` es el JSON ya validado y normalizado por Services\Rules. Maximo UN borrador y UNA publicada por conjunto: lo garantizan las columnas
-- draft_slot y pub_slot (valen 1 mientras la version es borrador o publicada y NULL en el resto; dos NULL no chocan en un indice UNIQUE).
CREATE TABLE IF NOT EXISTS rule_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  set_id BIGINT UNSIGNED NOT NULL,
  version INT UNSIGNED NOT NULL,
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  rules JSON NOT NULL,
  rule_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(200) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  published_by BIGINT UNSIGNED NULL,
  published_at DATETIME NULL,
  reverted_from INT UNSIGNED NULL,
  draft_slot TINYINT UNSIGNED NULL,
  pub_slot TINYINT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rule_versions_num (set_id, version),
  UNIQUE KEY uq_rule_versions_draft (set_id, draft_slot),
  UNIQUE KEY uq_rule_versions_pub (set_id, pub_slot),
  CONSTRAINT fk_rule_versions_set FOREIGN KEY (set_id) REFERENCES rule_sets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de aplicaciones por lead: que regla influyo y cuanto (puntos, alerta encolada, tarea creada, etiqueta, cola de revision). dedupe_key (UNIQUE) evita repetir un efecto
-- (alerta, tarea, etiqueta) para el mismo lead e intento aunque se republique la version o se recalcule. Sin clave foranea al lead: es un registro, no un dato vivo.
CREATE TABLE IF NOT EXISTS rule_applications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  set_id BIGINT UNSIGNED NOT NULL,
  version_id BIGINT UNSIGNED NOT NULL,
  rule_id VARCHAR(24) NOT NULL,
  rule_name VARCHAR(80) NOT NULL,
  kind ENUM('scoring','alerts','routing_tasks') NOT NULL,
  action VARCHAR(24) NOT NULL,
  points SMALLINT NULL,
  detail JSON NULL,
  dedupe_key VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rule_apps_dedupe (dedupe_key),
  KEY idx_rule_apps_lead (lead_id, created_at),
  KEY idx_rule_apps_rule (set_id, rule_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Simulaciones: corren sobre una version (normalmente el borrador) y NO tocan leads, eventos, tareas ni alertas; solo escriben aqui. El CSV sale de estas tablas.
CREATE TABLE IF NOT EXISTS rule_simulations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  set_id BIGINT UNSIGNED NOT NULL,
  version_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  params JSON NOT NULL,
  rules JSON NOT NULL,
  status ENUM('running','done','failed') NOT NULL DEFAULT 'running',
  total INT UNSIGNED NOT NULL DEFAULT 0,
  processed INT UNSIGNED NOT NULL DEFAULT 0,
  last_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  summary JSON NULL,
  error VARCHAR(200) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_rule_sims_set (set_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rule_simulation_rows (
  sim_id BIGINT UNSIGNED NOT NULL,
  lead_id BIGINT UNSIGNED NOT NULL,
  before_score TINYINT UNSIGNED NOT NULL,
  before_temp VARCHAR(14) NOT NULL,
  after_score TINYINT UNSIGNED NOT NULL,
  after_temp VARCHAR(14) NOT NULL,
  rules JSON NULL,
  alerts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  tasks TINYINT UNSIGNED NOT NULL DEFAULT 0,
  tags TINYINT UNSIGNED NOT NULL DEFAULT 0,
  review TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (sim_id, lead_id),
  CONSTRAINT fk_rule_sim_rows_sim FOREIGN KEY (sim_id) REFERENCES rule_simulations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 013_lead_modes.sql =====
-- 013_lead_modes: fase Q5c (vistas Tabla, Calendario y Cronología). SQL estándar (MariaDB y MySQL 8); el migrador registra la versión y no la repite.
-- 1) Una vista guardada recuerda también el modo (lista, tablero, tabla, calendario o cronología). NULL = la pantalla en la que se abre.
ALTER TABLE saved_views ADD COLUMN mode VARCHAR(12) NULL AFTER pipeline;
-- 2) Cronología global: los eventos de todos los leads por fecha (desc) con cursor (created_at, id); sin este índice cada página recorrería la tabla entera.
ALTER TABLE lead_events ADD KEY idx_events_created (created_at, id);
-- 3) Calendario por rango visible: tareas por fecha de vencimiento (hechas o no) y entregas programadas (jobs pendientes por tipo y hora).
ALTER TABLE tasks ADD KEY idx_tasks_due_range (deleted_at, due_at);
ALTER TABLE jobs ADD KEY idx_jobs_type_run (type, status, run_at);

-- ===== 014_cliente_ah.sql =====
-- 014_cliente_ah: fase AH (respuestas del cliente, 2026-11-20). NorthStar solo atiende Amazon Relay y dry van, y a un company driver le pide 2 años de experiencia.
-- Solo se cambia lo que sigue exactamente como lo sembró 003: si Carlos ya lo editó desde Configuración, no se toca. Estándar en MariaDB y MySQL 8.
UPDATE settings SET value = '["dry-van","amazon-relay"]'
 WHERE `key` = 'dispatched_equipment' AND value = '["dry-van","reefer","flatbed","box-truck","hotshot","power-only"]';
UPDATE settings SET value = '2' WHERE `key` = 'driver_min_years' AND value = '1';
-- Equipos y años mínimos dejan de ser provisionales; estados de contratación y tramos de experiencia siguen pendientes.
UPDATE settings SET value = '["hiring_states","scoring.driver.experience"]'
 WHERE `key` = 'provisional' AND value = '["dispatched_equipment","hiring_states","driver_min_years","scoring.driver.experience"]';

-- ===== 015_responsable_sla.sql =====
-- 015_responsable_sla: fase AM-operacion. SQL estándar (MariaDB 10.11 y MySQL 8); el migrador registra la versión y no la repite.
-- 1) Responsable del lead: id del usuario (admin activo) a cargo. NULL = sin asignar. Sin FK a propósito: si un usuario se borra, el lead queda "sin asignar" por la lógica
--    de la aplicación (Assignment::assignable) y no se bloquea el borrado. El índice cubre «Mis leads» y los filtros por responsable.
ALTER TABLE leads ADD COLUMN assigned_to BIGINT UNSIGNED NULL AFTER external_crm_id;
ALTER TABLE leads ADD KEY idx_leads_assigned (assigned_to, deleted_at);
-- 2) Tipo de una tarea creada por el sistema (p. ej. 'sla_first_contact': «Primer contacto con …»); NULL = tarea normal. Sirve para no duplicarla y para cerrarla sola al contactar.
ALTER TABLE tasks ADD COLUMN kind VARCHAR(24) NULL AFTER priority;
ALTER TABLE tasks ADD KEY idx_tasks_kind (kind, lead_id);

-- ===== 016_datos_privacidad.sql =====
-- 016_datos_privacidad: fase AM (frente «datos»). Lista de supresion (STOP de numeros que aun no son lead y borrado a peticion), anonimizacion,
-- fusion de duplicados e importacion CSV de leads. SQL estandar valido en MariaDB 10.11 y MySQL 8.

-- leads.anonymized_at: el lead se anonimizo a peticion del titular (irreversible). Se conservan id, fechas, fuente, etapa y puntuacion para las estadisticas.
-- leads.merged_into: este lead se fusiono en otro (tiene deleted_at; la ficha vieja redirige al principal).
ALTER TABLE leads ADD COLUMN anonymized_at DATETIME NULL;
ALTER TABLE leads ADD COLUMN merged_into BIGINT UNSIGNED NULL;
ALTER TABLE leads ADD KEY idx_leads_merged (merged_into);

-- Lista de supresion. NUNCA guarda el telefono ni el correo en claro: solo HMAC-SHA256 (clave derivada de APP_KEY) del valor normalizado
-- (telefono E.164, correo en minusculas). kind: phone | email. reason: sms_stop (el titular respondio STOP por SMS) | erasure (borrado a peticion).
-- Una razon `erasure` nunca se rebaja a sms_stop; START por SMS solo quita las de razon sms_stop.
CREATE TABLE suppression (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind VARCHAR(8) NOT NULL,
  value_hash CHAR(64) NOT NULL,
  reason VARCHAR(20) NOT NULL,
  source_lead_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suppression (kind, value_hash),
  KEY idx_suppression_reason (reason, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Importaciones CSV de leads (ruta /importar). El archivo vive en storage/imports/<token>.csv (0600) y se borra al terminar.
-- status: uploaded | queued | running | done | failed | cancelled. mapping = columna del CSV -> campo del lead. problems = primeras filas con problema (sin datos personales).
CREATE TABLE lead_imports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  token CHAR(32) NOT NULL,
  filename VARCHAR(160) NOT NULL,
  tag VARCHAR(40) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'uploaded',
  delimiter_char VARCHAR(4) NOT NULL DEFAULT ',',
  encoding VARCHAR(16) NOT NULL DEFAULT 'UTF-8',
  total_rows INT UNSIGNED NOT NULL DEFAULT 0,
  mapping JSON NULL,
  options JSON NULL,
  processed INT UNSIGNED NOT NULL DEFAULT 0,
  created_count INT UNSIGNED NOT NULL DEFAULT 0,
  duplicate_count INT UNSIGNED NOT NULL DEFAULT 0,
  rejected_count INT UNSIGNED NOT NULL DEFAULT 0,
  problems JSON NULL,
  error VARCHAR(300) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_import_token (token),
  KEY idx_imports_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 017_automatizacion.sql =====
-- 017_automatizacion: fase AM (frente «automatizacion y correcciones»).
--  1) Reglas por eventos y por tiempo: un tipo nuevo de conjunto, `automation` (disparadores: cambio de etapa, sin primer contacto tras N horas, tarea vencida, consentimiento revocado).
--  2) Avisos de regla en la campana (rule_notices).
--  3) Webhooks salientes genericos: registro de entregas con idempotencia por event_id (outbound_deliveries). La configuracion (URL, secreto cifrado, eventos) vive en settings.
--  4) La simulacion de reglas de eventos cuenta avisos de campana y webhooks (dos columnas nuevas en rule_simulation_rows).

ALTER TABLE rule_sets MODIFY kind ENUM('scoring','alerts','routing_tasks','automation') NOT NULL;
ALTER TABLE rule_applications MODIFY kind ENUM('scoring','alerts','routing_tasks','automation') NOT NULL;

ALTER TABLE rule_simulation_rows ADD COLUMN bells TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE rule_simulation_rows ADD COLUMN hooks TINYINT UNSIGNED NOT NULL DEFAULT 0;

-- Avisos que una regla puso en la campana. Cada aviso es una clave distinta en notification_reads ('rule_notice:<id>'): se marca leido por usuario como los demas.
CREATE TABLE IF NOT EXISTS rule_notices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  set_id BIGINT UNSIGNED NOT NULL,
  rule_id VARCHAR(24) NOT NULL,
  rule_name VARCHAR(80) NOT NULL,
  text VARCHAR(200) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rule_notices_created (created_at),
  KEY idx_rule_notices_lead (lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Entregas del webhook saliente generico. event_id (UNIQUE) = idempotencia: un mismo evento no se encola dos veces. El cuerpo se guarda tal como se firmo (los reintentos reenvian
-- exactamente lo mismo). Sin datos de contacto salvo que la configuracion tenga «incluir contacto»; se purga a los 30 dias.
CREATE TABLE IF NOT EXISTS outbound_deliveries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id VARCHAR(40) NOT NULL,
  event VARCHAR(30) NOT NULL,
  lead_id BIGINT UNSIGNED NULL,
  payload JSON NOT NULL,
  status ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  http_status SMALLINT UNSIGNED NULL,
  last_error VARCHAR(190) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_outbound_event (event_id),
  KEY idx_outbound_created (created_at),
  KEY idx_outbound_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 018_correo_prospectos.sql =====
-- 018_correo_prospectos: correos en lote a prospectos FMCSA por segmentos (fase AQ, 2026-11-25; el cliente lo pidió en la reunión del 2026-11-24).
--  1) prospect_campaigns: una campaña = un segmento (estado, flota, antigüedad de la autoridad, estado del prospecto) + asunto y cuerpo propios.
--     status: draft | sending | paused | done | cancelled. test_sent_at: hace falta una prueba enviada DESPUÉS de la última edición para lanzar.
--  2) prospect_campaign_recipients: la foto de destinatarios al lanzar (uno por prospecto y campaña) y su resultado; opened_at/open_count = píxel de apertura (orientativo).
--  3) prospects_fmcsa: baja de correo (email_opt_out_at) y último correo enviado (last_emailed_at, para no repetir dentro del periodo de espera).

CREATE TABLE IF NOT EXISTS prospect_campaigns (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  segment JSON NOT NULL,
  subject VARCHAR(190) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  paused_reason VARCHAR(190) NULL,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  test_sent_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  launched_by BIGINT UNSIGNED NULL,
  launched_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_pcamp_status (deleted_at, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prospect_campaign_recipients (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  campaign_id BIGINT UNSIGNED NOT NULL,
  prospect_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'queued',
  skip_reason VARCHAR(60) NULL,
  error VARCHAR(255) NULL,
  sent_at DATETIME NULL,
  opened_at DATETIME NULL,
  open_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pcr (campaign_id, prospect_id),
  KEY idx_pcr_status (campaign_id, status),
  KEY idx_pcr_sent (status, sent_at),
  KEY idx_pcr_prospect (prospect_id),
  CONSTRAINT fk_pcr_campaign FOREIGN KEY (campaign_id) REFERENCES prospect_campaigns (id),
  CONSTRAINT fk_pcr_prospect FOREIGN KEY (prospect_id) REFERENCES prospects_fmcsa (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE prospects_fmcsa ADD COLUMN email_opt_out_at DATETIME NULL AFTER dnc_at;
ALTER TABLE prospects_fmcsa ADD COLUMN last_emailed_at DATETIME NULL AFTER email_opt_out_at;
-- La lista de supresión (suppression.reason es VARCHAR(20)) guarda también la baja de correo de un prospecto: reason 'email_unsub' (Suppression::EMAIL_UNSUB).

-- ===== 019_campanas_seguimiento.sql =====
-- 019_campanas_seguimiento: segundo correo, clics y respuestas de las campañas a prospectos (fase AT, 2026-11-25; Carlos: «empieza por todas las de captación saliente»).
--  1) prospect_campaigns: segundo correo opcional a los N días (followup_days 0 = sin segundo correo) con asunto y cuerpo propios.
--  2) prospect_campaign_recipients: clic en un enlace del correo (clicked_at, click_count; /r/{token}), respuesta leída del buzón (replied_at) y estado del
--     segundo correo en la misma fila (fu_status: queued | sent | failed | skipped; fu_sent_at; fu_skip_reason).
--  3) prospects_fmcsa.email_replied_at: el prospecto respondió a un correo; entra en la «Lista de hoy» hasta que se le llame.

ALTER TABLE prospect_campaigns ADD COLUMN followup_days TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER body;
ALTER TABLE prospect_campaigns ADD COLUMN followup_subject VARCHAR(190) NULL AFTER followup_days;
ALTER TABLE prospect_campaigns ADD COLUMN followup_body MEDIUMTEXT NULL AFTER followup_subject;

ALTER TABLE prospect_campaign_recipients ADD COLUMN clicked_at DATETIME NULL AFTER open_count;
ALTER TABLE prospect_campaign_recipients ADD COLUMN click_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER clicked_at;
ALTER TABLE prospect_campaign_recipients ADD COLUMN replied_at DATETIME NULL AFTER click_count;
ALTER TABLE prospect_campaign_recipients ADD COLUMN fu_status VARCHAR(10) NULL AFTER replied_at;
ALTER TABLE prospect_campaign_recipients ADD COLUMN fu_sent_at DATETIME NULL AFTER fu_status;
ALTER TABLE prospect_campaign_recipients ADD COLUMN fu_skip_reason VARCHAR(60) NULL AFTER fu_sent_at;
ALTER TABLE prospect_campaign_recipients ADD KEY idx_pcr_email (email);

ALTER TABLE prospects_fmcsa ADD COLUMN email_replied_at DATETIME NULL AFTER last_emailed_at;

-- ===== 020_prospeccion.sql =====
-- 020_prospeccion: llamadas en frío más ágiles y contacto automático (fase AU, 2026-11-25; Carlos: «enfoquémonos en optimizar al máximo el manejo de los prospectos»).
--  1) prospects_fmcsa.qual: lo que se averigua en la llamada (contacto, correo dado por teléfono, equipo, cuenta de Relay, si ya tiene dispatcher, mejor horario).
--     Pasa al lead al convertirlo.
--  2) prospects_fmcsa.callback_exact: el siguiente intento tiene HORA pedida por el prospecto («llámame a las 3»), no la de por defecto (9:00 a. m. ET).
--  3) prospect_auto_mails: el correo automático tras una llamada sin respuesta (uno por prospecto, como mucho). Estados: queued | sent | skipped | failed.

ALTER TABLE prospects_fmcsa ADD COLUMN qual JSON NULL AFTER fmcsa_data;
ALTER TABLE prospects_fmcsa ADD COLUMN callback_exact TINYINT(1) NOT NULL DEFAULT 0 AFTER next_call_at;

CREATE TABLE prospect_auto_mails (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  prospect_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'queued',
  skip_reason VARCHAR(60) NULL,
  error VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pam_prospect (prospect_id),
  KEY idx_pam_sent (status, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 021_vonage.sql =====
-- 021_vonage: llamadas a prospectos desde el navegador con la Voice API de Vonage (fase AV, 2026-11-25; Carlos: «podemos conectarnos por API a Vonage para manejar las llamadas»).
-- Una fila por llamada: se crea al pulsar «Llamar con Vonage» (status requested, con un ticket de un solo uso que el webhook answer exige), pasa a dialing cuando Vonage
-- pide el NCCO y la actualizan los eventos del tramo al teléfono del prospecto (ringing, answered, completed, busy, unanswered, timeout, rejected, failed, cancelled).
-- duration = segundos del tramo al prospecto (solo si contestó); price y rate como los manda Vonage (EUR según su documentación).

CREATE TABLE prospect_voice_calls (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  prospect_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  ticket CHAR(32) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'requested',
  conversation_uuid VARCHAR(64) NULL,
  app_uuid VARCHAR(64) NULL,
  pstn_uuid VARCHAR(64) NULL,
  answered_at DATETIME NULL,
  ended_at DATETIME NULL,
  duration INT UNSIGNED NULL,
  price DECIMAL(10,5) NULL,
  rate DECIMAL(10,5) NULL,
  disconnected_by VARCHAR(16) NULL,
  reject_reason VARCHAR(60) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pvc_ticket (ticket),
  KEY idx_pvc_conv (conversation_uuid),
  KEY idx_pvc_prospect (prospect_id, created_at),
  KEY idx_pvc_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 022_captacion_aw.sql =====
-- 022_captacion_aw: más leads desde la prospección (fase AW, 2026-11-25; Carlos: «realiza todo lo que consideres que nos ayudará a captar más leads con el CRM»).
--  1) prospects_fmcsa.lang: idioma que prefiere el transportista (en | es | NULL = sin saber). Se anota en la llamada; decide el idioma del guion, de los correos
--     automáticos y de las campañas (segmento por idioma) y pasa al lead al convertirlo.
--  2) prospect_campaigns.lang: idioma de la campaña (pie, baja y variables en ese idioma).
--  3) prospect_auto_mails.kind: los correos automáticos ahora son una cadencia: intro (al entrar en la lista), missed (tras no contestar, el de la fase AU)
--     y breakup (último correo cuando se agotan los intentos). Uno de cada tipo por prospecto, como mucho.

ALTER TABLE prospects_fmcsa ADD COLUMN lang CHAR(2) NULL AFTER qual;
ALTER TABLE prospect_campaigns ADD COLUMN lang CHAR(2) NOT NULL DEFAULT 'en' AFTER segment;
ALTER TABLE prospect_auto_mails ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'missed' AFTER prospect_id;
ALTER TABLE prospect_auto_mails ADD UNIQUE KEY uq_pam_kind (prospect_id, kind);
ALTER TABLE prospect_auto_mails DROP INDEX uq_pam_prospect;

-- ===== 023_agentes.sql =====
-- 023_agentes: agentes de llamadas en frío (fase BC, 2026-12-18; Carlos: «que el que llama no pueda usar la data como infiltrado y todo se centralice en el CRM»).
--  1) users.role admite 'caller': solo ve y trabaja los prospectos que un administrador le asigna (ver Responder::user y Prospects::scope).
--  2) prospects_fmcsa.assigned_to / assigned_at: a qué agente está asignado el prospecto (NULL = bolsa general, solo administradores).
--     Al desactivar a un agente sus prospectos abiertos vuelven a la bolsa.

ALTER TABLE users MODIFY role ENUM('admin','viewer','caller') NOT NULL DEFAULT 'admin';
ALTER TABLE prospects_fmcsa ADD COLUMN assigned_to BIGINT UNSIGNED NULL AFTER lang;
ALTER TABLE prospects_fmcsa ADD COLUMN assigned_at DATETIME NULL AFTER assigned_to;
ALTER TABLE prospects_fmcsa ADD KEY idx_prospects_assigned (assigned_to, status);

-- ===== 024_listas_guiones_apps.sql =====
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

-- ===== 025_fuentes_prospectos.sql =====
-- 025_fuentes_prospectos: fuentes nuevas de prospectos (fase BG, 2026-12-19).
-- Además de las autoridades recién concedidas (source 'socrata'), la búsqueda diaria trae, de los mismos datos abiertos de FMCSA:
--   'fmcsa_pending'    solicitudes de autoridad en trámite (AuthHist con op_auth_status = Pending)
--   'fmcsa_reinstated' autoridades reactivadas tras una suspensión (Reinstated o Reinstated - insurance coverage restored)
--   'fmcsa_inspection' carriers con autoridad de 24 meses o menos que acaban de pasar una inspección en carretera
-- signal_at guarda la fecha de esa señal (solicitud, reactivación o inspección): ordena la prioridad y explica por qué está en la lista.

ALTER TABLE prospects_fmcsa ADD COLUMN signal_at DATE NULL AFTER authority_granted_at;

-- ===== 026_calificacion_prospectos.sql =====
-- 026_calificacion_prospectos: calificación A/B/C/D de cada prospecto, nombre del dueño y datos de FMCSA para cruzar (fase BH, 2026-12-19).
--  owner_name     company_officer_1 del censo de FMCSA (el dueño o responsable): «¿Hablo con Nelson?» en lugar de «¿hablo con el dueño?»
--  grade          A, B, C o D; grade_score 0 a 100; grade_factors lista de [motivo, puntos] para explicarla
--  enriched_at    cuándo se cruzaron censo ampliado (millas, operación), inspecciones de 12 meses y suspensiones; NULL = pendiente (el cron lo completa)
-- Las millas, el tipo de operación, las inspecciones, las sacadas de servicio y las suspensiones van en fmcsa_data (JSON), como el resto de datos de FMCSA.

ALTER TABLE prospects_fmcsa ADD COLUMN owner_name VARCHAR(120) NULL AFTER dba;
ALTER TABLE prospects_fmcsa ADD COLUMN grade CHAR(1) NULL AFTER completeness;
ALTER TABLE prospects_fmcsa ADD COLUMN grade_score TINYINT UNSIGNED NULL AFTER grade;
ALTER TABLE prospects_fmcsa ADD COLUMN grade_factors JSON NULL AFTER grade_score;
ALTER TABLE prospects_fmcsa ADD COLUMN enriched_at DATETIME NULL AFTER grade_factors;
CREATE INDEX idx_pf_grade ON prospects_fmcsa (grade, grade_score);
CREATE INDEX idx_pf_enriched ON prospects_fmcsa (enriched_at);

