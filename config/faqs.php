<?php

/*
|--------------------------------------------------------------------------
| Questions on the home page
|--------------------------------------------------------------------------
| Shown in the home page's question section (/#faq), marked up there as
| FAQPage, and found by the site search. There is no separate FAQ page.
|
| Answers are plain text (they also go into JSON-LD). Only claim what the
| product does today; for anything not available, say so and name the
| government route where there is one.
*/

// Read here directly: config() is not ready while config files load.
$billing = require __DIR__ . '/billing.php';

return [

    'general' => [
        [
            'q' => 'Do I need a card to sign up?',
            'a' => 'No. Your first ' . $billing['included_invoices'] . ' invoices and ' . $billing['included_quotations'] . ' quotations are included.',
        ],
        [
            'q' => 'Do I need a GSTIN to use it?',
            'a' => 'No. Start with your business name and state. Add your GSTIN later and new bills become tax invoices.',
        ],
        [
            'q' => 'Can I bill a customer in another state?',
            'a' => 'Yes. CGST and SGST are charged within your state, and IGST when the customer is in another state. It is picked for you.',
        ],
        [
            'q' => 'Can I file GSTR-1 from Apna Invoice?',
            'a' => 'You or your CA file it on the GST portal. Apna Invoice prepares the tables from your invoices and gives you the JSON file to upload.',
        ],
        [
            'q' => 'Does it generate e-invoices (IRN) or e-way bills?',
            'a' => 'It makes the JSON files to upload on the government portals. The IRN and e-way bill number you get there then print on the invoice.',
        ],
        [
            'q' => 'Does it work without internet?',
            'a' => 'Yes, once you have signed in on that device. New entries stay on the device and are sent when the internet is back. An invoice gets its number at that time.',
        ],
        [
            'q' => 'Can I use it on my phone?',
            'a' => 'Yes, with the same account. One login works on one computer and one phone at a time.',
        ],
        [
            'q' => 'Can my CA see my books?',
            'a' => 'Yes. Add your CA to your team with the Accountant/CA role.',
        ],
    ],

];
