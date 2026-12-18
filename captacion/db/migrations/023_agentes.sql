-- 023_agentes: agentes de llamadas en frío (fase BC, 2026-12-18; Carlos: «que el que llama no pueda usar la data como infiltrado y todo se centralice en el CRM»).
--  1) users.role admite 'caller': solo ve y trabaja los prospectos que un administrador le asigna (ver Responder::user y Prospects::scope).
--  2) prospects_fmcsa.assigned_to / assigned_at: a qué agente está asignado el prospecto (NULL = bolsa general, solo administradores).
--     Al desactivar a un agente sus prospectos abiertos vuelven a la bolsa.

ALTER TABLE users MODIFY role ENUM('admin','viewer','caller') NOT NULL DEFAULT 'admin';
ALTER TABLE prospects_fmcsa ADD COLUMN assigned_to BIGINT UNSIGNED NULL AFTER lang;
ALTER TABLE prospects_fmcsa ADD COLUMN assigned_at DATETIME NULL AFTER assigned_to;
ALTER TABLE prospects_fmcsa ADD KEY idx_prospects_assigned (assigned_to, status);
