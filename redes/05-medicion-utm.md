# Medición, UTM y atribución

## Qué ya captura el sitio
`assets/js/main.js` guarda utm_source, utm_medium, utm_campaign, utm_term, utm_content, referrer (sin query) y landing en `localStorage` 30 días, sin cookies, y los manda en el campo oculto `attr` de los formularios de solicitud (`/careers/apply/`). `app/forms/lead.php` lo saneará (hasta 100 caracteres por campo; usa solo minúsculas, números, guion y guion bajo). `?ref=` está apagado (módulo de referidos desactivado), no usarlo.
Limitaciones: el formulario de `/contact/` no está documentado como captor de UTM (comprobar antes de depender de él); la atribución depende de JS; los clics a WhatsApp NO llevan UTM.

## Convención de UTM
`utm_source` = plataforma: `instagram`, `facebook`, `tiktok`, `youtube`
`utm_medium` = `social` (post/Reel), `bio` (enlace de perfil), `group` (respuesta en grupo), `story`
`utm_campaign` = `AAAAMM_pilar` p. ej. `202612_relay`, `202612_costos`, `202612_evidencia`
`utm_content` = `AAAAMMDD_formato_idioma` p. ej. `20261214_reel_en`
`utm_term` = no se usa (reservado para anuncios).

Ejemplo: `https://northstarfreightsolutions.us/amazon-relay-dispatch/?utm_source=instagram&utm_medium=bio&utm_campaign=202612_relay&utm_content=20261214_reel_en`

Reglas: todo en minúsculas; una sola fuente de verdad en la hoja `tablero` (abajo); no reutilizar `utm_content`.

## Atribución de WhatsApp (el punto débil)
Los clics a WhatsApp no pasan UTM. Solución sin tocar el sitio: **código de pieza en el mensaje prellenado**, p. ej. `https://wa.me/<NUMERO>?text=Hi%2C%20I%20saw%20your%20Reel%20%28R1214%29%20about%20Relay.` Jhonatan anota el código cuando entra el mensaje. El número va SOLO en el enlace de la bio (cambiará; no en imágenes ni videos).
Propuesta a decidir (toca el sitio, no se ejecuta): ruta de redirección `/go/<codigo>` que registre el clic y mande a WhatsApp, para no depender del número.

## Tablero
Hoja única (Google Sheets, a crear con confirmación de Carlos) con una fila por pieza:
`fecha | plataforma | formato | idioma | pilar | utm_campaign | utm_content | código WhatsApp | alcance | guardados | compartidos | clics bio | mensajes WhatsApp | leads CRM | calificados | firmados | notas`
Revisión semanal (lunes): qué pilar/formato/hora tuvo más mensajes (no solo alcance). Los datos de leads salen de `/reportes` del CRM filtrando por fuente.

## Lo que NO se hace sin decisión
Anuncios pagados, Meta Lead Ads, pixel de Meta/TikTok, webhooks de Meta en el CRM (no probado), comprar listas. Meta Business: falta definir titular.
