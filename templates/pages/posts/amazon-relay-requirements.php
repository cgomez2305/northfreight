<?php
/** Cuerpo de /blog/amazon-relay-requirements/ (PostRelayRequirements.html). Ver post.php para el contrato. */
$hl = 'requirements';
$takeaways = [
    'Insurance: Amazon lists $1,000,000 in auto liability, $1,000,000 per occurrence and $2,000,000 aggregate in general liability, and at least $100,000 in cargo.',
    'New authority: you can apply early, but Amazon requires 180 days of active authority to haul loads.',
    'Amazon updates these numbers, so confirm them on relay.amazon.com before you buy or change a policy.',
    'Keep your company details consistent everywhere you register.',
    'Once you are in, your scorecard matters: it follows the loads you book and how you run them.',
];
$toc = [
    ['who', 'Who can sign up'],
    ['new-authority', 'Does Amazon Relay accept new authority?'],
    ['safety', 'Safety record'],
    ['insurance', 'Insurance'],
    ['equipment', 'Equipment and technology'],
    ['approval', 'The approval steps'],
    ['after', 'After approval: keep the account healthy'],
];
$faqLink = '<a href="https://relay.amazon.com/faq" rel="noopener">official Amazon Relay FAQ</a>';
$related = [
    ['code' => 'ARTICLE', 'title' => 'How the Relay load board works', 'text' => 'One-ways, round trips and blocks.', 'href' => '/blog/amazon-relay-load-board/'],
    ['code' => 'GUIDE', 'title' => 'Trucking glossary', 'text' => 'SCAC, power only and the rest of the terms.', 'href' => '/resources/glossary/'],
    ['code' => 'SERVICE', 'title' => 'Amazon Relay dispatch', 'text' => 'The desk books and protects your Relay account.', 'href' => '/amazon-relay-dispatch/', 'dark' => true],
];
?>
<h2 class="t-prose-h2" id="who">Who can sign up</h2>
<p>Amazon Relay is a program for motor carriers, and Amazon decides who qualifies. These are the basics it lists for U.S. carriers:</p>
<ul>
  <li>A DOT number with interstate authority and a valid MC number.</li>
  <li>FMCSA registration as a carrier, authorized for property and for hire.</li>
  <li>No minimum fleet size: a carrier with one truck can apply.</li>
</ul>
<p>We checked the requirements in this article on December 28, 2026. Amazon can change them at any time, so read the <?= $faqLink ?> before you apply.</p>

<h2 class="t-prose-h2" id="new-authority">Does Amazon Relay accept new authority?</h2>
<p>You can apply with a new authority, but you cannot haul right away. Amazon asks for 180 days of active authority before you move Relay loads, and says you can still apply before you reach that date.</p>
<p>Use the wait to get ready:</p>
<ul>
  <li>Count 180 days from the date your authority became active, not from the date you filed.</li>
  <li>Keep your insurance active without gaps and your FMCSA record up to date.</li>
  <li>Protect your inspections, because Amazon looks at your safety record too.</li>
  <li>Run other freight in the meantime. The desk works with newly issued MC authorities and books <a href="<?= e(url('/dry-van-dispatch/')) ?>">dry van loads through brokers</a>.</li>
</ul>

<h2 class="t-prose-h2" id="safety">Safety record</h2>
<p>Amazon compares your application with your FMCSA data. These are the limits it publishes:</p>
<ul>
  <li>Safety rating: Satisfactory, None or Not Rated.</li>
  <li>Unsafe Driving and Hours of Service scores: below 60%.</li>
  <li>Vehicle Maintenance, Controlled Substances and Alcohol, and Driver Fitness scores: below 75%.</li>
  <li>Driver violation rate: 35% or lower.</li>
  <li>Vehicle violation rate: 50% or lower.</li>
</ul>

<h2 class="t-prose-h2" id="insurance">Insurance</h2>
<p>These are the Amazon Relay insurance requirements published for U.S. carriers:</p>
<ul>
  <li><strong>Auto liability:</strong> at least $1,000,000 per occurrence, including $50,000 of trailer replacement coverage.</li>
  <li><strong>Commercial general liability:</strong> at least $1,000,000 per occurrence and $2,000,000 in the aggregate.</li>
  <li><strong>Cargo insurance:</strong> at least $100,000.</li>
  <li><strong>Workers' compensation:</strong> in every jurisdiction where your company operates.</li>
  <li><strong>Employer's liability:</strong> at least $100,000 per occurrence.</li>
</ul>
<p>Two points deserve a question to Amazon or your agent. Amazon's own <a href="https://relay.amazon.com/blog/intro-to-amazon-relay/understanding-amazon-relay-insurance-requirements" rel="noopener">insurance guide</a> ties workers' compensation to companies with W-2 employees, and it describes the $50,000 as trailer interchange coverage for semis. If you are an owner-operator with no employees, or you run a box truck, ask how each one applies to you.</p>
<p>Send this list to your insurance agent before you ask for a quote. Then renew early: if your coverage lapses, you cannot book or haul Relay loads until it is reinstated. Amazon asks for the renewed details at least 5 days before your policy ends.</p>
<?php $callout(); ?>

<h2 class="t-prose-h2" id="equipment">Equipment and technology</h2>
<p>Amazon lists this equipment for Relay:</p>
<ul>
  <li><strong>Tractors:</strong> day cabs and sleeper cabs.</li>
  <li><strong>Box trucks:</strong> 16 and 26 foot, with a working tuck-under lift gate.</li>
  <li><strong>Trailers:</strong> 53 foot dry van and reefer, among others.</li>
</ul>
<p>There are loads with an Amazon trailer and loads that need yours, so check the load details before you accept. Your drivers also need the Relay app on their phones for check-ins and tracking.</p>

<h2 class="t-prose-h2" id="approval">The approval steps</h2>
<ol>
  <li>Start the application on <strong>relay.amazon.com</strong> with your DOT number.</li>
  <li>Enter your company details exactly as they appear in your FMCSA record.</li>
  <li>Verify your contact information with the one-time password.</li>
  <li>Add your equipment, insurance and payment information.</li>
  <li>Wait for the review. Amazon says it usually takes 1 to 3 weeks.</li>
  <li>Once approved, complete the Relay 101 course and add your drivers and equipment. Each driver goes through identity verification and a background check.</li>
</ol>
<p>If you are rejected, read the reason. Amazon says that in many cases you can apply again once the problem is fixed, for example insurance, authority or documents. Serious compliance issues may rule out a new application.</p>

<h2 class="t-prose-h2" id="after">After approval: keep the account healthy</h2>
<p>Relay tracks how you perform on the loads you book. A healthy scorecard keeps more freight available to you. That is where a dispatch desk helps: booking loads that fit your drivers' hours, keeping the app active and documenting every incident. <a href="<?= e(url('/amazon-relay-dispatch/')) ?>">See our Amazon Relay dispatch service</a>.</p>
