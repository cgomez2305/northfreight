<?php
/**
 * /resources/bol-template/ (DocBol.html): hero con la imagen del BOL real, What's inside + descarga directa (/downloads/, index.php),
 * ejemplo relleno campo por campo, How to use it, qué exige la norma y qué tipo usar, FAQ y relacionados.
 * Las dos imágenes (en blanco y ejemplo ficticio) salen del PDF con bin/make-bol-previews.py. Formulario: POST a esta misma URL (name, email, format, website=honeypot, form_ts, csrf).
 * Archivos en assets/downloads/ (bol-template.pdf / .docx), generados con bin/make-bol.py.
 */
require_once NS_ROOT . '/templates/partials/kit.php';

$doc = [
    'inside' => [
        ['Shipper & consignee', 'names, addresses, contacts and pickup / delivery numbers'],
        ['Carrier block', 'carrier name, MC# and USDOT, trailer and seal numbers'],
        ['Reference numbers', 'BOL #, PRO #, PO and load numbers in one place'],
        ['Freight table', 'handling units, pieces, description, weight and NMFC class'],
        ['Special instructions', 'appointments, temperature, hazmat flags and accessorials'],
        ['Three signatures', 'shipper, driver and receiver, with date and time for detention proof'],
    ],
    'formats' => [['pdf', 'PDF (fill on screen or print)'], ['docx', 'Word (fill on your computer)']],
    'direct'  => [['/downloads/bol-template.pdf', 'Download the PDF'], ['/downloads/bol-template.docx', 'Download for Word']],
    'submit'  => 'Download the BOL template',
    'notice'  => 'this is a generic template. Check it against what your shippers, brokers and receivers require before you use it.',
    'inside_title' => 'Every field of the BOL template, already in place',
    'steps_title' => 'Fill it in four steps',
    'steps' => [
        ['Fill the header', 'Shipper, consignee, pickup and delivery numbers straight from the rate confirmation.'],
        ['Describe the freight', 'Pieces, weight and class. Count before signing. The driver signs for what is on the trailer.'],
        ['Sign at pickup', 'Shipper and driver sign; write the seal number and in/out times.'],
        ['Get the POD', 'Receiver signs on delivery. Send a clear photo to the desk the same day.'],
    ],
    'related' => [
        ['path' => '/blog/lumper-fees-detention-pay/', 'code' => 'ARTICLE', 'title' => 'Lumper fees & detention pay', 'text' => 'How to document both and actually get reimbursed.'],
        ['path' => '/load-tracking/', 'code' => 'SERVICE', 'title' => 'Load tracking & check calls', 'text' => 'Times, photos and PODs logged by the desk.'],
        ['path' => '/trucking-back-office/', 'code' => 'SERVICE', 'title' => 'Trucking back office', 'text' => 'BOLs, PODs and invoices organized for you.', 'dark' => true],
    ],
];

// Imagen del documento: enlaza a la versión grande para poder leerla o ampliarla en el móvil.
$sheet = static function (string $base, string $alt, string $label, bool $eager = false): string {
    return '<a class="co-sheet" href="' . e(asset('img/' . $base . '-1600.webp')) . '" aria-label="' . e($label) . '">'
        . ns_img(['base' => $base, 'alt' => $alt, 'sizes' => '(min-width:1025px) 560px, 92vw', 'eager' => $eager]) . '</a>';
};
$aside = '<div class="co-sheet-wrap">' . $sheet('bol-template-blank', 'Blank printable bill of lading template with shipper, consignee, carrier, freight table and three signature boxes', 'Open the blank BOL template at full size', true) . '</div>';

// Ejemplo relleno, campo por campo (tras el formulario)
$fields = [
    ['BOL number, PRO number and date', 'The BOL number identifies this shipment. The PRO number is the carrier\'s own tracking number, so leave it blank if you do not use one.'],
    ['Shipper and consignee', 'Who sends the freight and who receives it, with the full address and a contact at each dock.'],
    ['Carrier', 'Your company name, MC and USDOT numbers, the driver, the truck, the trailer and the seal number.'],
    ['Reference numbers', 'PO, load, pickup and delivery numbers. Copy them from the rate confirmation exactly as written.'],
    ['Freight charges', 'Prepaid if the shipper pays, collect if the consignee pays, third party if someone else does, such as a broker.'],
    ['Freight description', 'Handling units are what the forklift moves, such as pallets. Pieces are the cases on them. Add the weight, and the NMFC number and class if the load ships LTL.'],
    ['Special instructions and flags', 'Appointments, temperature, liftgate, lumper or anything the driver has to know.'],
    ['Times in and out', 'Write them at both docks. They support a detention claim.'],
    ['Signatures and exceptions', 'Shipper and driver sign at pickup, the receiver at delivery. Write any shortage or damage before anyone signs.'],
];
ob_start(); ?>
<section class="section" aria-labelledby="doc-example">
  <div class="container stack">
    <?php partial('section-head', ['title' => 'Sample bill of lading, filled out', 'id' => 'doc-example', 'lead' => 'Here is how to fill out a BOL, field by field. The companies, numbers and dates in this example are made up.']); ?>
    <div class="co-example">
      <figure class="co-example__pic">
        <?= $sheet('bol-template-example', 'Example of a completed bill of lading: 20 pallets of groceries from Dallas to Atlanta, with pickup and delivery times and two damaged cases noted', 'Open the filled out example at full size') ?>
        <figcaption class="co-form__note">Select the image to open it at full size.</figcaption>
      </figure>
      <ul class="co-list co-example__list">
        <?php foreach ($fields as $f): ?>
        <li><span><strong><?= e($f[0]) ?></strong><br><?= e($f[1]) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>
<?php
$doc['after_form'] = ob_get_clean();

// Qué exige la norma y qué formulario usar (tras los cuatro pasos)
ob_start(); ?>
<section class="section" aria-labelledby="doc-rules">
  <div class="container">
    <div class="co-rules">
      <div class="co-prose">
        <h2 class="t-h2-s" id="doc-rules">What a bill of lading must include</h2>
        <p>For interstate loads, <a href="https://www.law.cornell.edu/cfr/text/49/373.101" rel="noopener">federal rule 49 CFR 373.101</a> lists what a for-hire motor carrier's receipt or bill of lading has to show:</p>
        <ul>
          <li>Names of the shipper and the consignee</li>
          <li>Origin and destination points</li>
          <li>Number of packages</li>
          <li>Description of the freight</li>
          <li>Weight, volume or measurement, if it applies to the rate</li>
        </ul>
        <p>The template has a place for all of them. The rest of the fields, such as the seal, the times and the signatures, are there to protect you in a claim.</p>
      </div>
      <div class="co-prose">
        <h2 class="t-h2-s">Which BOL form do you need?</h2>
        <p><strong>Straight bill of lading.</strong> This template. The freight goes to the consignee named on it, and it is marked not negotiable.</p>
        <p><strong>Order bill of lading.</strong> A negotiable document that can be transferred to someone else. This template does not cover it.</p>
        <p><strong>The carrier's or shipper's own form.</strong> Many LTL carriers, large shippers and retailers have their own BOL. If they ask for it, use theirs.</p>
        <p><strong>Hazmat.</strong> The template has a column to flag hazardous materials, but those loads need shipping papers with more information. Do not rely on this form alone.</p>
      </div>
    </div>
  </div>
</section>
<?php
$doc['after_steps'] = ob_get_clean();

partial('hero', [
    'route'   => $route,
    'h1'      => 'Bill of lading {hl}template{/hl}',
    'eyebrow' => 'Free template',
    'lead'    => 'A straight bill of lading form you can fill on screen or print blank, with every field brokers, shippers and receivers expect. Free in PDF and Word. It is the same layout our desk files on every load.',
    'ctas'    => [
        ['label' => 'Download the PDF', 'href' => url('/downloads/bol-template.pdf')],
        ['label' => 'Download for Word', 'href' => url('/downloads/bol-template.docx'), 'variant' => 'ghost'],
    ],
    'aside'   => $aside,
    'cls'     => 'co-hero',
]);
include __DIR__ . '/company/doc-body.php';
