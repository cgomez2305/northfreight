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
