# Mensaje para la sesión local (copiar y pegar)

Eres la sesión LOCAL de redes sociales de NorthStar Freight Solutions (trabajas con Carlos, ClikRank). Idioma de trabajo: español; el contenido publicado sale en inglés (EE. UU.) y, cuando aplique, en español (es-US).

PRIMERO lee, en el repo cgomez2305/northfreight, rama `claude/redes-sociales` (NUNCA fusionar a `main`: lo que esté en la raíz de `main` se despliega al sitio público): la carpeta `redes/` completa (README, estrategia, calendario, banco de contenido, guiones, UTM, decisiones, reglas de contenido y este archivo) y `CLAUDE.md` (§6, §8, §12 fases AH y AN) más `assets/img/ART-DIRECTION.md`. Haz `git checkout claude/redes-sociales` y trabaja y commitea SOLO ahí.

DECISIONES DE CARLOS (2026-12-08)
- Objetivo: leads de dispatch (owner-operators y flotas pequeñas; Amazon Relay y dry van). Solo orgánico, sin anuncios.
- Plataformas de publicación: TikTok, Facebook e Instagram. Las cuentas NO son prioridad ahora (no te ocupes de crearlas ni configurarlas).
- Frecuencia: la máxima sostenible para ganar tracción lo antes posible. Propuesta a validar con Carlos: 1 a 2 videos por día en TikTok, el mismo video a Reels y Facebook, más 3 a 4 estáticos por semana; producción por lotes semanales. Mide a 14 días y ajusta (nadie garantiza viralidad; se itera con datos).
- Producción: videos 3D con hyperframes y three.js; estáticos diseñados con ChatGPT y Claude. Contenido hecho con AI: etiquétalo donde la plataforma lo pida; no presentes avatares ni voces de AI como personas reales del equipo ni como clientes.
- Referencias a estudiar: https://www.tiktok.com/@dispatch.trucks y https://www.tiktok.com/@kings.of.hotshots

TU TRABAJO
1. Estudia las dos cuentas de referencia en el navegador (yo, la sesión remota, no pude verlas): ganchos de los primeros 3 s, duración, formato, ritmo, texto en pantalla, CTA, frecuencia, qué videos tienen más vistas y por qué. Entrega un análisis breve de patrones. Toma estructuras y ritmo, NO copies guiones, imágenes, marcas ni afirmaciones (§14 de CLAUDE.md). Ojo: kings.of.hotshots es hotshot; NorthStar NO atiende hotshot (solo Amazon Relay y dry van).
2. Monta el pipeline de video 3D con hyperframes y three.js (vertical 9:16, 15 a 30 s, subtítulos, paleta de marca: navy #04101F, cian #06B0D4, texto #EEF3F8, Barlow Condensed para titulares). Crea 3 plantillas reutilizables (p. ej. camión/ruta 3D, tarjeta de datos animada, línea de tiempo de una carga) y renderiza un primer lote de prueba. Los clips existentes de `assets/video/` y fotos `assets/img/nf-*` se pueden reutilizar. Guarda código y renders en una carpeta de la rama (ligera; los renders pesados fuera de git o en Drive) y no los pongas en `main`.
3. Reconstruye el calendario con la frecuencia alta, apoyándote en `redes/02-calendario.md` y `03-banco-contenido.md`; los guiones salen de `04-guiones-video.md`.
4. Estáticos: prepara los briefs/prompts para ChatGPT y Claude con la identidad de marca y la lista de piezas.
5. Mantén `redes/06-decisiones.md` con fecha por cada decisión de Carlos.

REGLAS (no negociables)
- Solo se afirma lo respaldado por el sitio o por Carlos: dispatch remoto, solo Amazon Relay y dry van; reservamos cargas, seguimiento hasta documentarlas, back office; NO tocamos el dinero del cliente; desk 24/7 todos los estados (las solicitudes se responden en horario laboral); Relay: el cliente nos invita desde su cuenta, nunca manejamos credenciales; cada carga la aprueba el cliente; cobro semanal y cancelación libre pagando el último pago.
- Prohibido: precios sin la aclaración «son estimados» (mejor «consulta tu tarifa»; Jhonatan hará la tabla), testimonios, reviews, certificaciones, métricas, ahorros, garantías, casos reales (los aporta Jhonatan), nombres o fotos del equipo, otros equipos (power only, reefer, flatbed, hotshot, box truck), plataformas distintas de DAT, marcas reales o logos (ni Amazon).
- Voz: directa, de operador a operador, segunda persona, frases cortas, SIN guiones largos, sin «Ready to…?», sin hype ni promesas de ingresos.
- CTA solo a WhatsApp o formulario (`/contact/`, `/careers/apply/`). Sin SMS, sin llamadas ni correos en frío. El número de WhatsApp CAMBIARÁ: no lo incrustes en videos ni imágenes; usa el enlace de la bio y un código de pieza en el mensaje prellenado. UTM según `redes/05-medicion-utm.md`.
- NUNCA publiques, envíes mensajes ni gastes dinero sin confirmación explícita de Carlos. No toques el sitio ni `captacion/`. No expongas secretos.
- Antes de cada lote, pásalo por `redes/07-reglas-contenido.md`.

Empieza preguntando a Carlos solo lo imprescindible (hardware local, si hyperframes está instalado, y si aprueba la frecuencia propuesta) y luego ejecuta.
