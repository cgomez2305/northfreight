<?php
/**
 * Bloques de FAQ reutilizables, por clave de página ($route['faq']).
 *
 * Cada ítem: ['q' => pregunta, 'a' => respuesta, 'link' => ['label'=>..., 'path'=>...] (opcional)].
 * `topic` (opcional, solo el home): índice de la foto del FAQ que se muestra al abrir la pregunta (partial faq, param image.topics).
 * Convención de placeholders: `{{ph:TEXTO}}` marca un dato pendiente del cliente.
 *   - phtext($s)  -> HTML escapado; cada token pasa por ph() ([ TEXTO ] en staging, vacío en producción).
 *   - phplain($s) -> texto plano para JSON-LD ("[TEXTO]").
 *   - faq_items($key) devuelve los ítems y, en producción, DESCARTA los que contengan un token,
 *     para que ninguna respuesta incompleta llegue a prod ni a FAQPage.
 */

// Vacantes reales (app/data/jobs.php): las preguntas del hub de carreras dependen de si hay vacantes publicadas.
$nsJobsActive = function_exists('jobs_active') ? jobs_active() : [];

return [

    // /careers/ (hub): preguntas de conductores. Solo se afirma lo que el sitio ya afirma; lo demás va con {{ph:…}} y se descarta en producción.
    'careers' => [
        [
            'q' => 'Is this a job offer?',
            'a' => 'For owner-operators, no. NorthStar is a dispatch service: the desk works as your dispatch desk while you keep running your own truck and approving every load.',
            'link' => ['label' => 'Owner operator partnership', 'path' => '/careers/owner-operators/'],
        ],
        [
            'q' => 'What does the desk handle for me?',
            'a' => 'We find and book the loads, deal with brokers, track every trip and keep the paperwork that gets you paid.',
        ],
        [
            'q' => 'Do I have to take every load you find?',
            'a' => 'No. You approve each one.',
        ],
        [
            'q' => 'How do I get started?',
            'a' => 'Send the short application or message us on WhatsApp. We learn your operation, agree on contacts and scope, and review how we will work together before the first load.',
            'link' => ['label' => 'Start the application', 'path' => '/careers/apply/'],
        ],
        [
            'q' => 'What does it cost?',
            'a' => 'Amazon Relay dispatch is a flat fee per truck, between $20 and $40 per truck depending on how many trucks you run. Dry van and booking outside Amazon is currently 5% of the truck\'s gross for the week. These figures are estimates, not fixed prices: your final rate also depends on how you reach us, for example by referral or through an ad campaign. Billing is weekly. Scope is agreed before we start, so you always know what the desk handles.',
        ],
        [
            'q' => 'What do I need to apply?',
            'a' => 'Carriers and owner-operators need an active authority, insurance, equipment and the company and equipment documents required to operate day to day. Drivers need at least two years of verifiable truck driving experience.',
        ],
        [
            'q' => 'I do not own a truck. Can you help me find a driving job?',
            'a' => $nsJobsActive
                ? 'Yes, when there are openings. The open company driver positions are listed on the CDL-A drivers page.'
                : 'Not right now: there are no company driver openings listed. If that changes, they will appear on this site.',
            'link' => $nsJobsActive ? ['label' => 'CDL-A company driver jobs', 'path' => '/careers/cdl-a-drivers/'] : null,
        ],
        [
            'q' => 'How will I get updates?',
            'a' => 'On WhatsApp, at every stage of the load.',
        ],
    ],

    // /careers/owner-operators/
    'careers-owner' => [
        [
            'q' => 'Is this an owner operator job?',
            'a' => 'No. It is a dispatch partnership: you keep running your own truck and the NorthStar desk works as your dispatch desk.',
        ],
        [
            'q' => 'How much does a dispatcher charge an owner-operator?',
            'a' => 'Amazon Relay dispatch is a flat fee per truck, between $20 and $40 per truck depending on how many trucks you run. Dry van and booking outside Amazon is currently 5% of the truck\'s gross for the week. These figures are estimates, not fixed prices: your final rate also depends on how you reach us, for example by referral or through an ad campaign. Billing is weekly. Scope is agreed before we start.',
        ],
        [
            'q' => 'Who decides which loads I run?',
            'a' => 'You do. You approve each load, and we tell you what we booked and why.',
        ],
        [
            'q' => 'What equipment do you dispatch?',
            'a' => 'We dispatch Amazon Relay and dry van freight. Tell us about your trucks and we will tell you honestly if we are a fit.',
        ],
        [
            'q' => 'Can you help if I am just getting my authority?',
            'a' => 'Yes. We work with newly issued MC authorities. You still need active insurance, equipment and the documents to operate, and we agree on scope before we start.',
        ],
        [
            'q' => 'Do you dispatch Amazon Relay loads?',
            'a' => 'Yes. Operational and administrative management of Amazon Relay accounts is a core part of what we do: booking, trip records, performance follow-up and disputes.',
            'link' => ['label' => 'Amazon Relay dispatch', 'path' => '/amazon-relay-dispatch/'],
        ],
        [
            'q' => 'Will I have one dispatcher or a team?',
            'a' => 'A team, not a single dispatcher. Updates reach you on WhatsApp, where you already work.',
        ],
        [
            'q' => 'What happens after I apply?',
            'a' => 'We confirm we received it, and the team reviews your application. If it looks like a fit, we get in touch the way you chose, on WhatsApp if you prefer, and together we agree on who approves loads, how and when we report, and which tasks the desk owns.',
        ],
    ],
    // FAQ global (doc de copy §FAQ) — textos exactos. Se usa en el home.
    'home' => [
        [
            'q' => 'How much does a truck dispatch service cost?',
            'topic' => 0,
            'a' => 'Amazon Relay dispatch is a flat fee per truck, between $20 and $40 per truck depending on how many trucks you run. Dry van and booking outside Amazon is currently 5% of the truck\'s gross for the week. These figures are estimates, not fixed prices: your final rate also depends on how you reach us, for example by referral or through an ad campaign. Billing is weekly. Scope is agreed before we start, so you always know what the desk handles.',
        ],
        [
            'q' => 'Do you dispatch Amazon Relay loads?',
            'topic' => 1,
            'a' => 'Yes. Operational and administrative management of Amazon Relay accounts is a core part of what we do: booking, trip records, performance follow-up and disputes.',
        ],
        [
            'q' => 'Do you only book loads?',
            'topic' => 2,
            'a' => 'No. We combine dispatch, load tracking and back-office work according to the scope we agree with you.',
        ],
        [
            'q' => 'What does a truck dispatcher do?',
            'topic' => 2,
            'a' => 'A truck dispatcher finds and books the loads, deals with brokers, tracks every trip and keeps the paperwork that gets you paid. At NorthStar one desk does all of it, and you approve every load.',
            'link' => ['label' => 'How truck dispatching works', 'path' => '/how-it-works/'],
        ],
        [
            'q' => 'How do we get started?',
            'topic' => 0,
            'a' => 'Send us a WhatsApp message. We learn your operation, agree on contacts and scope, and review how we will work together before the first load.',
        ],
        [
            'q' => 'Do you work with owner-operators?',
            'topic' => 3,
            'a' => 'Yes. We work with owner-operators and small fleets that run Amazon Relay and dry van freight. Tell us about your trucks and we will tell you honestly if we are a fit.',
        ],
        [
            'q' => 'Is there a dispatch company near me?',
            'topic' => 3,
            'a' => 'NorthStar is a remote dispatch desk, so you do not need an office nearby. We work with owner-operators and small fleets across the U.S. and keep you updated on WhatsApp.',
            'link' => ['label' => 'Talk to a dispatcher', 'path' => '/contact/'],
        ],
        [
            'q' => 'Do you offer night or after-hours dispatch?',
            'topic' => 2,
            'a' => 'Dispatch desk coverage is 24/7. Message the desk on WhatsApp to talk about the hours your trucks run.',
        ],
        [
            'q' => 'Do I need a contract?',
            'topic' => 0,
            'a' => 'Billing is weekly and you can cancel whenever you want: you settle your last weekly payment once you no longer need the service.',
        ],
    ],

    // /dispatch-for-owner-operators/ (copy-owner.md)
    'owner' => [
        [
            'q' => 'How much does a dispatcher charge an owner-operator?',
            'a' => 'Amazon Relay dispatch is a flat fee per truck, between $20 and $40 per truck depending on how many trucks you run. Dry van and booking outside Amazon is currently 5% of the truck\'s gross for the week. These figures are estimates, not fixed prices: your final rate also depends on how you reach us, for example by referral or through an ad campaign. Billing is weekly. Scope is agreed before we start.',
        ],
        [
            'q' => 'Do I have to take every load you find?',
            'a' => 'No. You approve each one.',
        ],
        [
            'q' => 'What equipment do you dispatch?',
            'a' => 'We dispatch Amazon Relay and dry van freight. Tell us about your trucks and we will tell you honestly if we are a fit.',
        ],
        [
            'q' => 'Do you work with a single truck?',
            'a' => 'Yes. The desk works with owner-operators who run one truck and with small fleets. Scope is agreed before we start.',
            'link' => ['label' => 'How we onboard', 'path' => '/how-it-works/'],
        ],
        [
            'q' => 'Can one desk handle Amazon Relay and dry van for me?',
            'a' => 'Yes. The same desk books Amazon Relay blocks and dry van loads outside Amazon, so you keep one team and one channel on WhatsApp.',
            'link' => ['label' => 'Amazon Relay dispatch', 'path' => '/amazon-relay-dispatch/'],
        ],
        [
            'q' => 'Who talks to the brokers?',
            'a' => 'The desk does. Brokers get check calls and ETAs without you picking up the phone, and every update reaches you on WhatsApp.',
            'link' => ['label' => 'Load tracking', 'path' => '/load-tracking/'],
        ],
        [
            'q' => 'Should I dispatch myself or use a dispatch service?',
            'a' => 'Dispatching yourself on a load board costs no fee, but the searching, broker setup, check calls and paperwork fall on you. A dispatch service takes that work off your day while you keep approving every load.',
            'link' => ['label' => 'Compare both ways', 'path' => '/careers/owner-operators/'],
        ],
    ],

    // /load-tracking/ (fase AP: respuestas ya afirmadas en el sitio)
    'tracking' => [
        [
            'q' => 'What does load tracking include?',
            'a' => 'Every trip is followed from pickup to POD, with ETAs, arrivals and departures logged and kept with the load.',
        ],
        [
            'q' => 'How do I get tracking updates?',
            'a' => 'On WhatsApp, at every stage of the load, so you follow the trip in the channel you already use.',
            'link' => ['label' => 'How it works', 'path' => '/how-it-works/'],
        ],
        [
            'q' => 'What happens when a load has a problem?',
            'a' => 'Incidents are handled with evidence: arrival timestamps and photos stay on file, so detention or a dispute can be documented and followed up.',
            'link' => ['label' => 'How to get it paid', 'path' => '/blog/lumper-fees-detention-pay/'],
        ],
        [
            'q' => 'Is this load tracking software?',
            'a' => 'No. It is a service: the desk follows each trip, logs ETAs, arrivals and departures, keeps brokers informed and sends you the updates on WhatsApp. You do not install anything.',
        ],
    ],

    // /trucking-back-office/ (fase AZ: intención de búsqueda; solo alcance ya confirmado)
    'backoffice' => [
        [
            'q' => 'What do trucking back office services include?',
            'a' => 'Settlement preparation, dispute management, document organization, driver onboarding and account performance follow-up, according to the scope we agree with you.',
        ],
        [
            'q' => 'Does the back office handle my money?',
            'a' => 'No. We prepare and organize your paperwork. We do not handle your money: brokers, shippers or your factoring company pay you directly.',
            'link' => ['label' => 'Trucking glossary', 'path' => '/resources/glossary/'],
        ],
    ],

    // /how-it-works/ (fase AZ: preguntas informativas de la consulta «how does truck dispatching work»)
    'how' => [
        [
            'q' => 'What is the difference between a dispatcher and a freight broker?',
            'a' => 'A dispatcher is the person or team that finds and books loads for a carrier, deals with brokers, tracks every trip and keeps the paperwork. A broker is a licensed intermediary who connects shippers with carriers and pays the carrier for the load.',
            'link' => ['label' => 'Trucking glossary', 'path' => '/resources/glossary/'],
        ],
        [
            'q' => 'Do I need a dispatcher, or can I dispatch myself?',
            'a' => 'You can dispatch yourself on a load board, and many owner-operators do. A dispatch desk makes sense when you would rather drive than search boards, set up with brokers and chase paperwork. Every decision stays yours either way.',
            'link' => ['label' => 'Compare both ways', 'path' => '/careers/owner-operators/'],
        ],
    ],

    // /amazon-relay-dispatch/ (copy-relay.md)
    'relay' => [
        [
            'q' => 'What is Amazon Relay?',
            'a' => 'Amazon Relay is Amazon\'s load board and app for carriers, where loads, trips and blocks are booked and followed. Amazon decides who is approved, and the desk works inside your account once you are.',
            'link' => ['label' => 'Amazon Relay requirements', 'path' => '/blog/amazon-relay-requirements/'],
        ],
        [
            'q' => 'What does Amazon Relay dispatch include?',
            'a' => 'The desk searches and coordinates loads, plans the work, tracks drivers and trips, monitors your account performance and handles operational or payment disputes with evidence, according to the scope we agree with you.',
        ],
        [
            'q' => 'Do you need access to my Relay account?',
            'a' => 'You invite us from your own Amazon Relay account, through Amazon\'s own administration protocol, so we never handle your login credentials. Scope is agreed before we start.',
        ],
        [
            'q' => 'Can you help a new Relay carrier?',
            'a' => 'Yes. We work with newly issued MC authorities. Amazon decides who is approved and asks for 180 days of active authority before you haul Relay loads, so we agree on scope and next steps with you before we start.',
        ],
        [
            'q' => 'Do you also dispatch non-Relay loads?',
            'a' => 'Yes. We book dry van freight through brokers.',
            'link' => ['label' => 'Dry van dispatch', 'path' => '/dry-van-dispatch/'],
        ],
        [
            'q' => 'How much does Amazon Relay dispatch cost?',
            'a' => 'Amazon Relay dispatch is a flat fee per truck, between $20 and $40 per truck depending on how many trucks you run. Dry van and booking outside Amazon is currently 5% of the truck\'s gross for the week. These figures are estimates, not fixed prices: your final rate also depends on how you reach us, for example by referral or through an ad campaign. Billing is weekly. Scope is agreed before we start, so you always know what the desk handles.',
            'link' => ['label' => 'What dispatchers charge', 'path' => '/blog/how-much-does-truck-dispatch-cost/'],
        ],
    ],

    // /dry-van-dispatch/ (copy-dryvan.md)
    'dryvan' => [
        [
            'q' => 'Which load boards do you use?',
            'a' => 'We search freight on DAT.',
        ],
        [
            'q' => 'Do you book backhauls?',
            'a' => 'Yes. We book backhauls so your truck does not come back empty.',
        ],
        [
            'q' => 'How do I get updates?',
            'a' => 'On WhatsApp, at every stage of the load.',
            'link' => ['label' => 'Load tracking', 'path' => '/load-tracking/'],
        ],
        [
            'q' => 'How much does dry van dispatch cost?',
            'a' => 'Amazon Relay dispatch is a flat fee per truck, between $20 and $40 per truck depending on how many trucks you run. Dry van and booking outside Amazon is currently 5% of the truck\'s gross for the week. These figures are estimates, not fixed prices: your final rate also depends on how you reach us, for example by referral or through an ad campaign. Billing is weekly. Scope is agreed before we start, so you always know what the desk handles.',
            'link' => ['label' => 'What dispatchers charge', 'path' => '/blog/how-much-does-truck-dispatch-cost/'],
        ],
    ],

    // Recursos y blog: textos movidos desde las plantillas (sin cambios). Se leen con route_faq_items($route).
    'tool-rpm' => [
        [
            'q' => 'What is the difference between loaded and all-in rate per mile?',
            'a' => 'Loaded RPM divides the pay by the miles with freight on the trailer, and it is the number brokers quote. All-in RPM also counts the deadhead miles to reach the shipper, so it shows what the truck really earns for every mile it drives.',
        ],
        [
            'q' => 'What is a good rate per mile?',
            'a' => 'It depends on your lane, equipment, season and, above all, your own cost per mile. A load is worth booking when the net per mile covers your fixed and variable costs plus what you want to earn. Our desk checks this on every load before booking.',
        ],
        [
            'q' => 'Should I include the fuel surcharge?',
            'a' => 'Yes. Use the total you will be paid for the load. If the rate confirmation lists line haul and fuel surcharge separately, add both.',
        ],
        [
            'q' => 'Does a dispatcher fee change the math?',
            'a' => 'Yes. If you pay a percentage of the gross, subtract it from the load pay before comparing loads. Ask us how NorthStar charges.',
        ],
    ],
    'tool-ifta' => [
        [
            'q' => 'How is fleet MPG calculated for IFTA?',
            'a' => 'Total miles in all jurisdictions divided by total gallons bought in the quarter. That single MPG is applied to every state to get the taxable gallons.',
        ],
        [
            'q' => 'What are net taxable gallons?',
            'a' => 'Taxable gallons (state miles ÷ fleet MPG) minus the gallons you bought in that state. If you bought more fuel than you burned there, the result is negative and becomes a credit.',
        ],
        [
            'q' => 'When are IFTA returns due?',
            'a' => 'Quarterly, on the last day of the month after each quarter ends: April 30, July 31, October 31 and January 31.',
        ],
        [
            'q' => 'Can the desk keep my IFTA records?',
            'a' => 'Yes. Our back office keeps miles and fuel receipts organized per load so the quarterly numbers are ready when you or your accountant file.',
        ],
    ],
    'doc-bol' => [
        [
            'q' => 'Is the BOL template really free?',
            'a' => 'Yes. The PDF and Word files download directly, without an account or an email. Use them for your own business.',
        ],
        [
            'q' => 'Is this BOL template fillable?',
            'a' => 'Yes. You can type in the PDF on your computer and print it, or print it blank and fill it by hand. The Word version is editable, so you can add your logo or change fields.',
        ],
        [
            'q' => 'Who assigns the BOL number?',
            'a' => 'Whoever issues the document, usually the shipper. If you issue it yourself, use your own sequence and do not repeat numbers. The PRO number is different: the carrier assigns it to track the freight.',
        ],
        [
            'q' => 'Can I use this template for LTL freight?',
            'a' => 'Yes, it has columns for handling units, NMFC number and freight class. Many LTL carriers prefer their own BOL form, so ask the carrier before pickup.',
        ],
        [
            'q' => 'Is a bill of lading the same as a proof of delivery?',
            'a' => 'No. The BOL travels with the freight from pickup. Once the receiver signs it at delivery, that signed copy becomes the proof of delivery (POD) you need to get paid.',
        ],
        [
            'q' => 'Who usually provides the BOL?',
            'a' => 'Most shippers print their own. Carry a blank template for the loads where they do not, and always check that the details match your rate confirmation.',
        ],
        [
            'q' => 'Why write in and out times on the BOL?',
            'a' => 'Signed times on the BOL are the strongest evidence for a detention claim. Our desk logs them with photos on every load.',
        ],
    ],
    'doc-agreement' => [
        [
            'q' => 'Is this template legal advice?',
            'a' => 'No. It is a starting point that shows what a fair dispatch agreement usually covers. Have it reviewed for your state and your business before you sign.',
        ],
        [
            'q' => 'Should a dispatcher ever control my authority?',
            'a' => 'No. You keep your MC and USDOT authority. A dispatcher acts on your behalf with limited authorization for paperwork and broker communication only.',
        ],
        [
            'q' => 'Can I see NorthStar\'s agreement before starting?',
            'a' => '{{ph:confirm with the client whether NorthStar sends its agreement before onboarding, and who reviewed it}}',   // sin respaldo todavía (informe de auditoría I1): oculta en producción
        ],
    ],
    'post-how-much-does-truck-dispatch-cost' => [
        [
            'q' => 'What is a dispatch fee?',
            'a' => 'A dispatch fee is what a dispatch service charges for finding and booking your loads and handling the work around them. It is usually a percentage of each load, a flat weekly fee per truck or a fixed fee per load.',
        ],
        [
            'q' => 'How is a dispatcher fee calculated?',
            'a' => 'It depends on the model: a share of what each load pays, a fixed amount per truck per week or a fixed amount per load. Ask what the fee is calculated on and what the service includes before you compare.',
        ],
        [
            'q' => 'Is a cheaper dispatcher always better?',
            'a' => 'Not necessarily. Compare what is included and how the dispatcher chooses loads. A lower fee on loads that pay less per mile can cost you more than a higher fee on better lanes.',
        ],
        [
            'q' => 'Do I need my own MC authority to use a dispatch service?',
            'a' => 'Yes. A dispatch service books loads under your carrier authority. If you lease on to another carrier, their dispatch usually handles your loads.',
        ],
        [
            'q' => 'Can I try a dispatch service before committing?',
            'a' => 'Many services, including NorthStar, start with a conversation about your trucks and lanes. Ask for the agreement in advance and check the notice period.',
        ],
    ],
    'post-amazon-relay-requirements' => [
        [
            'q' => 'What insurance do I need for Amazon Relay?',
            'a' => 'Amazon lists at least $1,000,000 per occurrence in auto liability with $50,000 of trailer replacement coverage, $1,000,000 per occurrence and $2,000,000 aggregate in general liability, $100,000 in cargo, workers\' compensation and $100,000 in employer\'s liability. Confirm the current list on relay.amazon.com.',
        ],
        [
            'q' => 'Does Amazon Relay require cargo insurance?',
            'a' => 'Yes. Amazon lists at least $100,000 in cargo insurance for U.S. carriers.',
        ],
        [
            'q' => 'What are the insurance requirements for box trucks on Amazon Relay?',
            'a' => 'The official Relay FAQ does not publish separate minimums for box trucks. Amazon\'s insurance guide mentions the $50,000 in trailer interchange coverage for semis only, so confirm with Amazon how it applies to a box truck.',
        ],
        [
            'q' => 'How old does my MC need to be for Amazon Relay?',
            'a' => 'Amazon asks for 180 days of active authority before you haul Relay loads. You can apply before that.',
        ],
        [
            'q' => 'Do I need my own trailer for Amazon Relay?',
            'a' => 'It depends on the load. Check the load details inside Relay and the current requirements on relay.amazon.com before you book.',
        ],
        [
            'q' => 'How long does Amazon Relay approval take?',
            'a' => 'Amazon says it usually approves or rejects applications within 1 to 3 weeks. Having your FMCSA and insurance information consistent and ready helps.',
        ],
        [
            'q' => 'Can a dispatcher manage my Relay account?',
            'a' => 'Yes, with your authorization. NorthStar books and monitors Relay loads for carriers and follows up on scorecard issues.',
        ],
    ],
    'post-amazon-relay-load-board' => [
        [
            'q' => 'Can I negotiate Amazon Relay rates?',
            'a' => 'Most loads are booked at the posted rate. Some freight is offered at different prices over time, which is why monitoring the board matters.',
        ],
        [
            'q' => 'What happens if I cancel a Relay load?',
            'a' => 'Cancellations count against your scorecard, especially close to pickup. Book only loads you can cover.',
        ],
        [
            'q' => 'Do I need the Relay app?',
            'a' => 'Yes. Drivers use it for check-ins and tracking on every load.',
        ],
    ],
    'post-lumper-fees-detention-pay' => [
        [
            'q' => 'Who pays the lumper fee?',
            'a' => 'Usually the shipper or receiver, through the broker. The driver often pays first and is reimbursed with the receipt.',
        ],
        [
            'q' => 'How long is detention free time?',
            'a' => 'It is set in each rate confirmation. Two hours is common, but always check the document for your load.',
        ],
        [
            'q' => 'What if the broker refuses detention?',
            'a' => 'Send the signed times and messages you sent while waiting. Without that record, claims are hard to win.',
        ],
    ],
];
