-- 025_fuentes_prospectos: fuentes nuevas de prospectos (fase BG, 2026-12-19).
-- Además de las autoridades recién concedidas (source 'socrata'), la búsqueda diaria trae, de los mismos datos abiertos de FMCSA:
--   'fmcsa_pending'    solicitudes de autoridad en trámite (AuthHist con op_auth_status = Pending)
--   'fmcsa_reinstated' autoridades reactivadas tras una suspensión (Reinstated o Reinstated - insurance coverage restored)
--   'fmcsa_inspection' carriers con autoridad de 24 meses o menos que acaban de pasar una inspección en carretera
-- signal_at guarda la fecha de esa señal (solicitud, reactivación o inspección): ordena la prioridad y explica por qué está en la lista.

ALTER TABLE prospects_fmcsa ADD COLUMN signal_at DATE NULL AFTER authority_granted_at;
