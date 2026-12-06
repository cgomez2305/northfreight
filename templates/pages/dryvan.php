<?php
/**
 * /dry-van-dispatch/ — DryVan.html. Disponibles: $route, $cfg y helpers.
 * Orden: hero con foto · Every step of the dry van load (ol g3, 6 pasos) · One desk behind every dry van load (foto ancha con tarjeta solapada y lista de comprobación, patrón B) · FAQ sobre gris (pre-CTA). El CTA final lo pone el layout.
 */
require_once NS_ROOT . '/templates/partials/kit.php';

$steps = [
    'Load search & rate negotiation',
    'Route planning by HOS',
    'Broker packets & rate cons',
    'Check calls & ETAs',
    'BOL & POD collection',
    'Detention documentation',
];

partial('hero', [
    'route' => $route,
    'cls'   => 'sa-hero--dryvan sa-hero--lead560',
    'h1'    => 'Dry van {hl}dispatch service{/hl}',
    'lead'  => 'Dry van freight, booked and followed by one desk. We search the boards, negotiate the rate, coordinate pickup and delivery and keep every document on file.',
    'ctas'  => [
        ['label' => 'Talk to a dispatcher', 'href' => wa($route['wa']), 'wa' => true, 'arrow' => true],
    ],
    'image' => ['base' => 'nf-hero-dry-van', 'alt' => 'Open dry van trailer at a loading dock with pallets of boxed cargo, a pallet jack and a worker in a safety vest in golden light', 'pos' => '70% 50%'],
    'video' => 'dryvan-rear-doors',   // fase Y: video de Carlos (V07, avance hacia el interior del tráiler, 8 s, una pasada); póster de escritorio nf-hero-dry-van-vid
]);

// Resumen "In short" (SEO/GEO): editable aquí. Solo información que ya está en el copy de esta página; sin cifras, tarifas ni promesas nuevas.
partial('summary', summary_for($route));
?>
<section class="section" aria-labelledby="dv-steps">
  <div class="container stack">
    <?php partial('section-head', ['id' => 'dv-steps', 'title' => 'Every step of the dry van load']); ?>
    <ol class="g3 sa-ol">
      <?php foreach ($steps as $i => $s): ?>
        <li><?php partial('card', ['variant' => $i === 5 ? 'dark' : 'light', 'cls' => 'sa-step', 'title' => $s]); ?></li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>

<section class="section" aria-labelledby="dv-flow">
  <div class="container stack">
    <?php partial('section-head', ['id' => 'dv-flow', 'title' => 'From the load board to the signed POD']); ?>
    <div class="sv-prose">
      <p class="t-body">We search freight on DAT and negotiate the rate for each load, and you approve every load before we book it. As part of our <a href="<?= e(url('/')) ?>">truck dispatch services</a>, we plan the route around your hours of service, send the broker packet and rate confirmation, and make the check calls so brokers get ETAs without you picking up the phone.</p>
      <p class="t-body">After delivery the <a href="<?= e(url('/trucking-back-office/')) ?>">trucking back office</a> collects the BOL and POD and documents detention when it applies, while <a href="<?= e(url('/load-tracking/')) ?>">load tracking</a> keeps you updated on WhatsApp at every stage. We also book backhauls so your truck does not come back empty. If you are an <a href="<?= e(url('/dispatch-for-owner-operators/')) ?>">owner-operator</a>, <a href="<?= e(url('/our-desk/')) ?>">meet the desk</a> that does the work.</p>
    </div>
  </div>
</section>

<?php partial('photo-card', [
    'id'      => 'dv-desk',
    'flip'    => true,
    'title'   => 'One desk behind every dry van load',
    'lead'    => 'The same desk books, tracks and documents every load, as one team.',
    'image'   => ['base' => 'nf-check-dry-van-interior', 'alt' => 'Inside an empty dry van trailer, looking out through the open rear doors toward a warehouse with loading docks', 'pos' => '50% 55%'],
    'bgvideo' => 'dryvan-interior',   // fase Y: video de Carlos (V08, interior vacío del tráiler, 8 s, una pasada); póster de escritorio nf-check-dry-van-interior-vid
    'extra'   => ns_checks(['You approve every load', 'Updates on WhatsApp at every stage of the load', 'BOL and POD collected after delivery', 'Detention documented when it applies'], 'What working with the desk means'),
]); ?>

<?php ns_read_next([
    ['path' => '/how-it-works/', 'title' => 'How truck dispatching works with NorthStar', 'text' => 'How the desk takes on a new truck, from scope and contacts to the first load.', 'chips' => ['How it works']],
    ['path' => '/blog/how-much-does-truck-dispatch-cost/', 'title' => 'How much does truck dispatch service cost?', 'text' => 'What a dispatcher can charge for dry van freight and what the fee should include.', 'chips' => ['Article']],
]); ?>

<?php partial('faq', ['items' => route_faq_items($route), 'title' => 'Dry van dispatch questions', 'surface' => 'light', 'pre_cta' => true]); ?>
