<?php
/**
 * Índice del blog (Blog.html del prototipo). El cuerpo de cada artículo vive en su plantilla (templates/pages/post.php
 * + datos propios que volcará el coder de páginas); aquí solo el índice.
 *
 * Campos: slug, path, title, category (Dispatch|Amazon Relay|Paperwork & pay), minutes, excerpt, date, featured,
 *   type ('article' = página propia en /blog/SLUG/; 'link' = tarjeta del índice que apunta a un recurso),
 *   kind (etiqueta TOOL|GUIDE|TEMPLATE en las tarjetas 'link'), lead y toc (solo artículos).
 * date usa la convención {{ph:...}} (phtext()): '{{ph:Publish date}}' hasta que haya fecha real (YYYY-MM-DD).
 * published / modified (solo artículos): fechas ISO YYYY-MM-DD. 'published' lo fijó Carlos el 2026-11-23 (fechas elegidas a su criterio, no reales: cámbialas
 *   cuando haya una publicación real). 'modified' = última edición real del contenido.
 *   Alimentan datePublished/dateModified del JSON-LD Article y el byline (<time datetime>) del artículo.
 * image (opcional): ['base' => 'nombre-en-assets/img', 'alt' => '…'] foto de la tarjeta del índice (artículos y tarjetas 'link' de recursos); sin image la tarjeta va sin foto.
 * Orden = orden de aparición en la maqueta: destacado primero, luego el resto.
 */

return [
    [
        'slug'     => 'how-much-does-truck-dispatch-cost',
        'image'    => ['base' => 'nf-blog-cost', 'alt' => 'A calculator, curled fuel receipts, a coffee mug and a ballpoint pen on a worn wooden kitchen table beside a window'],
        'path'     => '/blog/how-much-does-truck-dispatch-cost/',
        'title'    => 'How much does truck dispatch service cost?',
        'category' => 'Dispatch',
        'minutes'  => 7,
        'excerpt'  => 'Percentage of the gross, flat weekly fee or per load: what each model really costs an owner-operator and what should be included.',
        'date'     => '{{ph:Publish date}}',
        'published' => '2026-11-02',   // fecha elegida por Carlos (2026-11-23: «fechas random no es problema»); cambiar aquí cuando haya una real
        'modified' => '2026-11-02',
        'featured' => true,
        'type'     => 'article',
        'lead'     => 'Most dispatch services charge a percentage of each load, a flat weekly fee or a fee per load. Here is how each model works, what should be included and what to watch for before you sign.',
        'toc'      => [
            'The three ways dispatchers charge',
            'What the math looks like',
            'What the fee should include',
            'Red flags before you sign',
            'How NorthStar charges',
        ],
    ],
    [
        'slug'     => 'amazon-relay-requirements',
        'image'    => ['base' => 'nf-blog-relay-requirements', 'alt' => 'A white hard hat and a folded high-visibility vest beside an open folder of blank pages and a clipboard on a steel table at a loading dock'],
        'path'     => '/blog/amazon-relay-requirements/',
        'title'    => 'Amazon Relay requirements for carriers',
        'category' => 'Amazon Relay',
        'minutes'  => 6,
        'excerpt'  => 'Authority, SCAC code, insurance, equipment and the steps to get approved on Amazon Relay.',
        'date'     => '{{ph:Publish date}}',
        'published' => '2026-11-05',   // fecha elegida por Carlos (2026-11-23: «fechas random no es problema»); cambiar aquí cuando haya una real
        'modified' => '2026-12-28',
        'featured' => false,
        'type'     => 'article',
        'lead'     => 'Before you can book a single Amazon Relay load, your company has to be approved. This is what Relay looks for, in plain language, and how to prepare your application.',
        'toc'      => [
            'Who can sign up',
            'Does Amazon Relay accept new authority?',
            'Safety record',
            'Insurance',
            'Equipment and technology',
            'The approval steps',
            'After approval: keep the account healthy',
        ],
    ],
    [
        'slug'     => 'amazon-relay-load-board',
        'image'    => ['base' => 'nf-blog-relay-load-board', 'alt' => 'An open laptop on the hood of a white truck in a freight yard at sunset, with a coiled blue air line in the foreground and rows of trailers behind'],
        'path'     => '/blog/amazon-relay-load-board/',
        'title'    => 'How the Amazon Relay load board works',
        'category' => 'Amazon Relay',
        'minutes'  => 6,
        'excerpt'  => 'One-way loads, round trips and blocks: how Relay freight is posted, booked and tracked.',
        'date'     => '{{ph:Publish date}}',
        'published' => '2026-11-09',   // fecha elegida por Carlos (2026-11-23: «fechas random no es problema»); cambiar aquí cuando haya una real
        'modified' => '2026-11-02',
        'featured' => false,
        'type'     => 'article',
        'lead'     => 'Relay freight does not work like a regular broker load board. Loads are posted with a rate, booked in a click and tracked through the Relay app. Here is how it fits together.',
        'toc'      => [
            'What you will find on the board',
            'Searching and filtering',
            'Booking and assigning a driver',
            'Why the scorecard matters',
            'Where a dispatcher helps',
        ],
    ],
    [
        'slug'     => 'lumper-fees-detention-pay',
        'image'    => ['base' => 'nf-blog-lumper-detention', 'alt' => 'Stretch-wrapped pallets in a warehouse loading bay in late-afternoon sun, with a wall clock above an open dock door and a worker far in the background'],
        'path'     => '/blog/lumper-fees-detention-pay/',
        'title'    => 'Lumper fees and detention pay: how to get paid for both',
        'category' => 'Paperwork & pay',
        'minutes'  => 5,
        'excerpt'  => 'What to document at the dock so lumper receipts and detention hours turn into money on your settlement.',
        'date'     => '{{ph:Publish date}}',
        'published' => '2026-11-12',   // fecha elegida por Carlos (2026-11-23: «fechas random no es problema»); cambiar aquí cuando haya una real
        'modified' => '2026-11-02',
        'featured' => false,
        'type'     => 'article',
        'lead'     => 'Lumper fees and detention are money you are owed, but only if they are documented the right way. What to do at the dock so they show up on your settlement.',
        'toc'      => [
            'What a lumper fee is',
            'How to get the lumper reimbursed',
            'How detention works',
            'The evidence that gets detention paid',
            'Putting it on the settlement',
        ],
    ],
    [
        'slug'     => 'rate-per-mile',
        'image'    => ['base' => 'nf-resource-rate-per-mile', 'alt' => 'A calculator and a folded road map on the dashboard of a truck cab at sunset, with an empty highway ahead'],
        'path'     => '/resources/rate-per-mile-calculator/',
        'title'    => 'Rate per mile: know if a load pays',
        'category' => 'Dispatch',
        'minutes'  => null,
        'excerpt'  => 'Loaded vs all-in rate per mile, fuel and what is left, with a free calculator.',
        'date'     => null,
        'featured' => false,
        'type'     => 'link',
        'kind'     => 'TOOL',
    ],
    [
        'slug'     => 'glossary',
        'image'    => ['base' => 'nf-resource-glossary', 'alt' => 'A fan of blank index cards, a worn leather notebook, reading glasses and a car key fob on a wooden desk by a window'],
        'path'     => '/resources/glossary/',
        'title'    => 'The trucking glossary for new owner-operators',
        'category' => 'Dispatch',
        'minutes'  => null,
        'excerpt'  => 'Deadhead, TONU, rate con, lumper: the words you hear on every broker call.',
        'date'     => null,
        'featured' => false,
        'type'     => 'link',
        'kind'     => 'GUIDE',
    ],
    [
        'slug'     => 'fill-a-bol',
        'image'    => ['base' => 'nf-resource-bol-template', 'alt' => 'A clipboard with a blank multi-part shipping form and a pen on a steel dock plate, with a pallet and a warm sunset behind'],
        'path'     => '/resources/bol-template/',
        'title'    => 'How to fill a bill of lading',
        'category' => 'Paperwork & pay',
        'minutes'  => null,
        'excerpt'  => 'Field by field, plus a free BOL template in PDF and Word.',
        'date'     => null,
        'featured' => false,
        'type'     => 'link',
        'kind'     => 'TEMPLATE',
    ],
];
