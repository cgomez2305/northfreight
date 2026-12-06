<?php
/**
 * /load-tracking/ — maqueta Tracking.html.
 * Orden: hero (texto + "Desk log" de ejemplo, sin foto) · What we log · Evidencia (foto ancha con tarjeta solapada y lista de comprobación, patrón B) · CTA final (lo imprime el layout).
 */
require_once NS_ROOT . '/templates/partials/kit.php';

$log = [
    ['06:12', 'Rate confirmation received & filed', ''],
    ['08:05', 'ETA sent to broker', ''],
    ['09:40', 'Driver checked in at shipper, photo attached', ''],
    ['11:55', 'Delay logged with timestamps for detention claim', ' log__row--on'],
    ['—', 'POD collected at delivery', ' sb-tr-end'],
];
$logs = ['Check calls & ETA updates', 'Arrival & departure times', 'Delays & detention clock', 'Incident photos & notes', 'BOL & POD'];

ob_start(); ?>
<div class="data-card sb-tr-card">
  <div class="data-card__head">
    <span class="data-card__label t-meta">Desk log · Example</span>
    <span class="data-card__status"><span class="data-card__dot pulse" aria-hidden="true"></span>LOAD #<?= ph('ID') ?> · IN TRANSIT</span>
  </div>
  <ol class="log">
    <?php foreach ($log as [$time, $text, $mod]): ?>
    <li class="log__row<?= $mod ?>"><span class="log__time"><?= e($time) ?></span><span class="log__text"><?= e($text) ?></span></li>
    <?php endforeach; ?>
  </ol>
</div>
<?php $aside = ob_get_clean();

partial('hero', [
    'route' => $route,
    'cls'   => 'sb-tr-hero',
    'h1'    => 'Load tracking and check calls {hl}for your trucks{/hl}',
    'lead'  => 'Every trip followed from pickup to POD. ETAs, arrivals and departures logged, incidents documented and brokers kept informed, so you are not on the phone.',
    'ctas'  => [['label' => 'Talk to a dispatcher', 'href' => wa($route['wa']), 'wa' => true, 'arrow' => true]],
    'image' => ['base' => 'nf-service-load-tracking', 'alt' => 'Over-the-shoulder view from inside a truck cab at sunset, with a hand on the steering wheel, a phone in the dash mount and the highway ahead', 'pos' => '55% 60%'],
    'video' => 'tracking-cab',   // fase AC: video de Carlos (V13, cabina con el teléfono en el soporte, 7,6 s, una pasada); póster de escritorio nf-service-load-tracking-vid
    'aside' => $aside,
]);

// Resumen "In short" (SEO/GEO): editable aquí. Solo información que ya está en el copy de esta página; sin cifras, tarifas ni promesas nuevas.
partial('summary', summary_for($route));
?>

<section class="section" aria-labelledby="tr-log">
  <div class="container stack">
    <?php partial('section-head', [ 'title' => 'What our load tracking logs', 'id' => 'tr-log']); ?>
    <ul class="g5 gap-12 sb-cells">
      <?php foreach ($logs as $i => $t): ?>
      <li><?php partial('card', ['size' => 'tile', 'variant' => $i === 4 ? 'dark' : 'light', 'code' => 'LOG · ' . sprintf('%02d', $i + 1), 'title' => $t, 'cls' => 'sb-tile']); ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<?php partial('photo-card', [
    'id'      => 'tr-proof',
    'title'   => 'Incidents are handled with evidence',
    'lead'    => 'When a broker questions a late arrival or detention, the record is already there: time, place and photos. Your claim starts with proof, not with a phone call.',
    'image'   => ['base' => 'nf-check-tracking-mirror', 'alt' => 'Truck side mirror at sunset reflecting a white trailer and the highway behind it', 'pos' => '70% 50%'],
    'bgvideo' => 'tracking-mirror',   // fase AC: video de Carlos (V14, espejo al atardecer, 8 s, una pasada); póster de escritorio nf-check-tracking-mirror-vid
    'extra'   => ns_checks(['Rate confirmation filed with the load', 'Evidence on file for detention and disputes', 'Updates on WhatsApp, where you already work', 'A record of every load'], 'What the desk keeps on file'),
    'link'    => route_is_live('/trucking-back-office/') ? ['label' => 'How our back office uses this evidence', 'href' => url('/trucking-back-office/')] : null,
]); ?>

<?php ns_read_next([
    ['path' => '/how-it-works/', 'title' => 'How truck dispatching works with NorthStar', 'text' => 'Where load tracking fits in a load, stage by stage.', 'chips' => ['How it works']],
    ['path' => '/blog/lumper-fees-detention-pay/', 'title' => 'Lumper fees and detention pay', 'text' => 'How to document both and actually get paid.', 'chips' => ['Article']],
]); ?>

<?php partial('faq', ['items' => route_faq_items($route), 'title' => 'Load tracking questions', 'pre_cta' => true]); ?>
