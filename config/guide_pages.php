<?php

/*
|--------------------------------------------------------------------------
| Guides (/gst-changes, /delivery-challan-format and others)
|--------------------------------------------------------------------------
| One page per document or topic people search for. The address, the sitemap,
| the footer, the share card and the links between guides all come from this
| list. The older guides (invoice, credit note, cash memo) have own views.
|
| Plain text only: the FAQs also go into JSON-LD. Say what is law, what is
| announced and what is only proposed. 'updated' is printed on the page.
| 'title' is the <h1> and the start of the <title>: at most 46 characters.
*/

return [

    'pages' => [

        'gst-changes' => [
            'published' => '2026-12-25',
            'updated' => '2026-12-25',
            'nav' => 'GST changes 2026-27',
            'title' => 'Latest GST changes for 2026 and 2027',
            'card' => ['Latest GST changes', 'for 2026 and 2027.', 'Discounts, scrap, e-invoices and', 'e-way bills, in plain words.'],
            'lead' => 'What changed in GST on 1 November 2026, what starts on 1 January 2027, and what is still only proposed. Written for shops and small businesses.',
            'description' => 'GST changes from 1 November 2026 and 1 January 2027: post-sale discounts, scrap under reverse charge, e-invoices, e-way bill numbers and current rates.',
            'keywords' => 'latest GST changes, GST changes 1 January 2027, GST changes November 2026, new GST rules 2027, 14 digit e-way bill number, GST on scrap reverse charge, e-invoice reverse charge',
            'intro' => 'The 57th GST Council met on 8 October 2026. Some of its decisions are now law through notifications, some start in the new year, and others wait for Parliament. The table keeps them apart, so you act only on what applies today.',
            'tables' => [
                [
                    'title' => 'In force since 1 November 2026',
                    'head' => ['Change', 'What it means for you'],
                    'rows' => [
                        ['Discounts after the sale', 'No earlier agreement is needed. You issue a credit note, and a registered buyer reverses the input tax credit on it (Notification 03/2026-Central Tax)'],
                        ['Plastic, tyre and e-waste scrap, used cooking oil', 'A registered buyer pays the GST under reverse charge when the seller is unregistered (Notification 04/2026-Central Tax (Rate))'],
                        ['TDS on scrap', 'A registered buyer keeps back 2% GST TDS when a contract with a registered seller is above ₹2.5 lakh before GST (Notification 07/2026-Central Tax). Metal scrap is covered too'],
                        ['Delivery through online platforms', 'The platform pays the GST on local delivery by unregistered persons, at 5% without input tax credit. Courier and postal services are left out'],
                        ['Isabgol (psyllium) seeds', 'Exempt from GST'],
                        ['Goods sent by metro rail', 'Accepted as a mode of transport on the e-way bill portal, with the transport document number'],
                    ],
                ],
                [
                    'title' => 'Starting on 1 January 2027',
                    'head' => ['Change', 'What it means for you'],
                    'rows' => [
                        ['E-invoice for reverse charge purchases', 'If e-invoicing applies to you, the invoice you make yourself for reverse charge purchases from unregistered persons, and for import of services, needs an IRN (Notification 04/2026-Central Tax)'],
                        ['Longer e-way bill numbers', 'GSTN has announced 14 digits in place of 12, and 11 in place of 10 for a consolidated e-way bill. Bills made earlier keep their number'],
                    ],
                ],
                [
                    'title' => 'Proposed, not yet law',
                    'head' => ['Proposal', 'Where it stands'],
                    'rows' => [
                        ['Late fee waiver for turnover up to ₹5 crore', 'For a GSTR-3B filed late but within the month it was due. Recommended by the Council. Keep to the due date until it is notified'],
                        ['Wider input tax credit', 'On items now blocked under Section 17(5), such as outdoor catering and samples given away. Needs a change in the Act'],
                        ['New way to correct GSTR-1 and GSTR-3B', 'Planned from the return of April 2027, after public comments'],
                        ['Yearly return with quarterly payment', 'For businesses up to ₹5 crore that sell only to consumers. Approved in principle'],
                    ],
                ],
                [
                    'title' => 'GST rates today',
                    'head' => ['Rate', 'Used for'],
                    'rows' => [
                        ['5%', 'Daily needs, most food items, medicines and many farm goods'],
                        ['18%', 'Most other goods and services'],
                        ['40%', 'Aerated and sugary drinks, luxury cars, tobacco products and pan masala'],
                        ['0%, 0.25% and 3%', 'Exempt items, rough diamonds, and gold and silver'],
                        ['6% or 12%', 'Bricks other than sand lime bricks: 6% without input tax credit, 12% with it'],
                    ],
                ],
            ],
            'sections' => [
                ['Giving a discount after the sale', 'Issue the credit note, show the taxable value and the GST on it, and ask a registered buyer to confirm in writing that the credit is reversed. The credit note must be declared by 30 November after the end of the financial year of the sale, or before the annual return if that is earlier.'],
                ['Buying scrap from an unregistered seller', 'Enter the purchase as reverse charge. The tax goes in Table 3.1(d) of GSTR-3B and is paid in cash. You can claim the credit in the same return if the goods are for your business.'],
                ['Checking your e-way bill entries', 'If you keep numbers in a register or another program, make room for 14 digits before 1 January 2027. Apna Invoice already takes 12 and 14.'],
            ],
            'app' => ['In Apna Invoice', 'Credit notes for discounts, reverse charge purchases, and 12 or 14 digit e-way bill numbers work today. The e-invoice file covers your sales. For reverse charge purchases, make the e-invoice on the government portal.'],
            'faqs' => [
                ['What are the GST rates in India now?', 'The main rates are 5% and 18%, with 40% on luxury and sin goods. Gold and silver are at 3%, and many essentials are exempt. The rates changed on 22 September 2025, and tobacco products and pan masala moved to 40% on 1 February 2026.'],
                ['Did the October 2026 Council meeting change GST rates?', 'There was no general change of rates. The meeting was mostly about registration, returns, refunds and notices, with a few items such as isabgol seeds and delivery services made clear.'],
                ['Will my old e-way bills stop working in January 2027?', 'The announcement is about the length of new numbers. An e-way bill made earlier keeps its 12-digit number and its own validity.'],
                ['Is e-invoicing now needed below ₹5 crore turnover?', 'No. The limit is still ₹5 crore in any financial year from 2017-18. What is new is that reverse charge self-invoices are covered from 1 January 2027 for businesses already under e-invoicing.'],
                ['Is the late fee on GSTR-3B waived for small businesses?', 'Not yet. The Council recommended it for turnover up to ₹5 crore when the return is filed in the month it was due. It needs a notification or a change in law first.'],
            ],
            'sources' => [
                ['GST Council press release, 8 October 2026 (PIB)', 'https://www.pib.gov.in/PressReleasePage.aspx?PRID=2320934'],
                ['Notifications on the CBIC tax information portal', 'https://taxinformation.cbic.gov.in/'],
                ['News and updates on the GST portal', 'https://www.gst.gov.in/newsandupdates'],
            ],
            'related' => ['pages.credit-note-format' => 'Credit note format', 'feature:e-invoice' => 'E-invoice software', 'feature:e-way-bill' => 'E-way bill software'],
        ],

        'delivery-challan-format' => [
            'published' => '2026-12-25',
            'updated' => '2026-12-25',
            'nav' => 'Delivery challan format',
            'title' => 'Delivery challan format under GST',
            'card' => ['Delivery challan', 'format under GST.', 'What Rule 55 asks for, when to use one,', 'and a sample to follow.'],
            'lead' => 'When goods may move on a delivery challan instead of an invoice, what Rule 55 asks for, and a sample you can follow.',
            'description' => 'Delivery challan format under GST Rule 55: the fields, a filled sample, three copies, job work and approval rules, and when an e-way bill is needed.',
            'keywords' => 'delivery challan format, delivery challan under GST, Rule 55 CGST, challan format for job work, delivery challan vs invoice, delivery challan copies, delivery note format',
            'intro' => 'A delivery challan goes with goods that move when there is no sale yet, or when a tax invoice cannot be made at that time. It is not a bill, and it does not ask for payment.',
            'sample' => ['Delivery Challan', 'DC-0014', [['Challan number and date', 'DC-0014, 5 December 2026'], ['Consignor', 'Sharma Electricals, Pune, GSTIN of the sender'], ['Consignee', 'Patil Contractors, Nashik, GSTIN if registered'], ['Reason', 'Goods sent on approval'], ['Vehicle', 'MH 12 AB 1234']],
                ['Item', 'HSN', 'Quantity', 'Taxable value'], [['LED panel light 18 W', '9405', '40 Nos', '₹18,000'], ['Copper wire 2.5 sq mm', '8544', '10 Roll', '₹21,500']], 'Total value of goods ₹39,500. Not a tax invoice.'],
            'tables' => [
                [
                    'title' => 'What a delivery challan must show',
                    'head' => ['Field', 'What Rule 55 asks for'],
                    'rows' => [
                        ['Number and date', 'A serial number of up to 16 characters, in one or more series'],
                        ['Sender', 'Name, address and GSTIN, if registered'],
                        ['Receiver', 'Name, address and GSTIN or UIN, if registered'],
                        ['Goods', 'HSN code and description'],
                        ['Quantity', 'Exact, or provisional when it is not known'],
                        ['Taxable value', 'Value of the goods being moved'],
                        ['Tax rate and amount', 'Only when the goods are going to the receiver as a supply'],
                        ['Place of supply', 'When the goods go to another state'],
                        ['Signature', 'Of the sender or an authorised person'],
                    ],
                ],
                [
                    'title' => 'When you can use one',
                    'head' => ['Situation', 'What to do next'],
                    'rows' => [
                        ['Job work', 'Goods should come back within one year, and capital goods within three years, or they count as a supply'],
                        ['Goods on approval', 'Invoice when the buyer accepts, and at the latest six months from the day they were sent'],
                        ['Quantity not known when sent', 'As with gas in liquid form. Invoice once the quantity is known'],
                        ['Goods sent in parts', 'Full invoice before the first part, then a challan with each later part and a copy of the invoice'],
                        ['Exhibition, repair or branch in the same registration', 'No sale takes place, so the challan is enough'],
                    ],
                ],
            ],
            'sections' => [
                ['Three copies', 'Mark the first "Original for consignee", the second "Duplicate for transporter" and the third "Triplicate for consigner".'],
                ['E-way bill on a challan', 'An e-way bill is needed when the value of the goods is above ₹50,000. Goods sent to another state for job work need one at any value.'],
                ['In your GST return', 'Challan numbers are listed in Table 13 of GSTR-1 with your other document series. There is no tax to report until a supply takes place.'],
            ],
            'app' => ['In Apna Invoice', 'Open Quotations and choose Delivery challan. It gets its own number series, prints with the reason for sending, and turns into a tax invoice when the customer keeps the goods.'],
            'faqs' => [
                ['Can I send goods on a delivery challan and invoice later?', 'Only in the cases the rules allow, such as job work, approval, or quantity not known at dispatch. For an ordinary sale of goods, the tax invoice is made at or before the goods are sent.'],
                ['Is GST charged on a delivery challan?', 'Not when there is no supply, as with job work or repair. The tax rate and amount are shown when the goods are being moved to the receiver as a supply.'],
                ['Is a delivery challan the same as an e-way bill?', 'No. The challan is your own document describing the goods. The e-way bill is made on the government portal and can be based on an invoice or a challan.'],
                ['Can an unregistered business use a delivery challan?', 'Yes. Leave out the GSTIN and tax fields. It still helps as proof of what was sent and to whom.'],
            ],
            'related' => ['feature:quotations' => 'Quotations and challans', 'feature:e-way-bill' => 'E-way bill software', 'pages.gst-invoice-format' => 'GST invoice format'],
        ],

        'proforma-invoice-format' => [
            'published' => '2026-12-25',
            'updated' => '2026-12-25',
            'nav' => 'Proforma invoice format',
            'title' => 'Proforma invoice format for India',
            'card' => ['Proforma invoice', 'format for India.', 'What to show, how it differs from', 'a tax invoice, and a sample.'],
            'lead' => 'What a proforma invoice is for, what to put on it, and how it differs from a quotation and a tax invoice.',
            'description' => 'Proforma invoice format for Indian businesses: what to include, a filled sample, proforma vs tax invoice vs quotation, and GST on advance payments.',
            'keywords' => 'proforma invoice format, proforma invoice meaning, proforma invoice vs tax invoice, proforma invoice GST, PI format, performa invoice format, proforma invoice sample India',
            'intro' => 'A proforma invoice shows the buyer exactly what the final bill will say, before the sale. Buyers use it to approve a purchase, apply for a loan or pay an advance. GST law does not set a format for it.',
            'sample' => ['Proforma Invoice', 'PI-0031', [['Number and date', 'PI-0031, 5 December 2026'], ['From', 'Sharma Electricals, Pune'], ['To', 'Kulkarni Infotech, Pune'], ['Valid until', '20 December 2026'], ['Payment', '50% in advance, balance on delivery']],
                ['Item', 'HSN', 'Quantity', 'Amount'], [['Inverter 1100 VA', '8504', '2 Nos', '₹14,000'], ['Tubular battery 150 Ah', '8507', '2 Nos', '₹26,000']], 'Taxable value ₹40,000. CGST 9% ₹3,600. SGST 9% ₹3,600. Total ₹47,200. This is not a tax invoice.'],
            'tables' => [
                [
                    'title' => 'Proforma invoice, quotation and tax invoice',
                    'head' => ['Point', 'Proforma invoice', 'Quotation', 'Tax invoice'],
                    'rows' => [
                        ['Purpose', 'Shows the final bill before the sale', 'Offers a price', 'Records the sale'],
                        ['Reported in GSTR-1', 'No', 'No', 'Yes'],
                        ['Input tax credit for the buyer', 'No', 'No', 'Yes'],
                        ['Number series', 'Its own', 'Its own', 'Continuous for the financial year'],
                        ['Can it be changed', 'Yes, until the sale', 'Yes', 'Only through a credit or debit note'],
                    ],
                ],
                [
                    'title' => 'What to put on it',
                    'head' => ['Field', 'What to show'],
                    'rows' => [
                        ['Heading', 'The words "Proforma Invoice", so no one takes it for a tax invoice'],
                        ['Parties', 'Your name, address and GSTIN, and the same for the buyer'],
                        ['Items', 'Description, HSN or SAC, quantity, rate and discount'],
                        ['Tax', 'The GST that will be charged, as CGST and SGST or IGST'],
                        ['Terms', 'Validity, delivery time and how much to pay in advance'],
                        ['Bank or UPI details', 'So that the buyer can pay'],
                    ],
                ],
            ],
            'sections' => [
                ['When an advance comes in', 'For services, GST is due when the advance is received, so give a receipt voucher and report it in Table 11 of GSTR-1. For goods, GST is due on the invoice and not on the advance.'],
                ['When the sale happens', 'Make a tax invoice with its own number and date. Do not reuse the proforma number, and do not count the proforma in your sales.'],
            ],
            'app' => ['In Apna Invoice', 'Open Quotations and choose Proforma invoice. When the buyer agrees, one click turns it into a draft tax invoice with the same items.'],
            'faqs' => [
                ['Is a proforma invoice a legal document?', 'It is a commercial document. It is not a tax invoice, so it creates no GST liability and the buyer cannot claim credit on it.'],
                ['Can a customer pay against a proforma invoice?', 'Yes, many do. Record it as an advance. When you supply, set the advance against the tax invoice.'],
                ['Should a proforma invoice show GST?', 'It should, so the buyer knows the full amount. Mark clearly that it is not a tax invoice.'],
                ['Is it proforma or performa invoice?', 'Proforma, from the Latin for "as a matter of form". Performa is a common misspelling of the same document.'],
            ],
            'related' => ['feature:quotations' => 'Quotations and proforma', 'pages.gst-invoice-format' => 'GST invoice format', 'guide:quotation-format' => 'Quotation format'],
        ],

        'bill-of-supply-format' => [
            'published' => '2026-12-25',
            'updated' => '2026-12-25',
            'nav' => 'Bill of supply format',
            'title' => 'Bill of supply format under GST',
            'card' => ['Bill of supply', 'format under GST.', 'For composition dealers and exempt goods,', 'with the Rule 49 fields.'],
            'lead' => 'Who issues a bill of supply instead of a tax invoice, what Rule 49 asks for, and the line composition dealers must print.',
            'description' => 'Bill of supply format under GST Rule 49: who must issue it, mandatory fields, a filled sample, the composition declaration, and bill of supply vs invoice.',
            'keywords' => 'bill of supply format, bill of supply under GST, bill of supply for composition dealer, bill of supply vs tax invoice, Rule 49 CGST, composition scheme bill format',
            'intro' => 'A registered seller who cannot charge GST on a sale issues a bill of supply. That covers dealers on the composition scheme, and anyone selling exempt goods or services.',
            'sample' => ['Bill of Supply', 'BS/26-27/0042', [['Number and date', 'BS/26-27/0042, 5 December 2026'], ['Seller', 'Sharma General Stores, Pune, with GSTIN'], ['Buyer', 'Patil Tiffin Service, Pune'], ['Declaration', 'Composition taxable person, not eligible to collect tax on supplies']],
                ['Item', 'HSN', 'Quantity', 'Value'], [['Basmati rice', '1006', '25 Kg', '₹2,750'], ['Toor dal', '0713', '10 Kg', '₹1,600']], 'Total ₹4,350. No GST is charged.'],
            'tables' => [
                [
                    'title' => 'What a bill of supply must show',
                    'head' => ['Field', 'What Rule 49 asks for'],
                    'rows' => [
                        ['Seller', 'Name, address and GSTIN'],
                        ['Number', 'A serial number of up to 16 characters, unique for the financial year'],
                        ['Date', 'The date of issue'],
                        ['Buyer', 'Name, address and GSTIN or UIN, if registered'],
                        ['HSN or SAC', 'For the goods or services'],
                        ['Description', 'Of the goods or services'],
                        ['Value', 'After any discount'],
                        ['Signature', 'Physical or digital, of the seller or an authorised person'],
                    ],
                ],
                [
                    'title' => 'Bill of supply or tax invoice',
                    'head' => ['Point', 'Bill of supply', 'Tax invoice'],
                    'rows' => [
                        ['Issued by', 'Composition dealers, and sellers of exempt items', 'Regular GST registered sellers'],
                        ['GST shown', 'None', 'CGST and SGST, or IGST'],
                        ['Credit for the buyer', 'None', 'Yes, if the buyer is registered and eligible'],
                        ['Return', 'CMP-08 and GSTR-4 for composition, Table 8 of GSTR-1 for exempt sales', 'GSTR-1 and GSTR-3B'],
                    ],
                ],
            ],
            'sections' => [
                ['For composition dealers', 'Print "composition taxable person, not eligible to collect tax on supplies" at the top of every bill. The tax is paid from your own pocket, at 1% for traders and manufacturers, 5% for restaurants and 6% for services.'],
                ['Selling both taxable and exempt items', 'For a buyer who is not registered, one "invoice-cum-bill of supply" can cover both (Rule 46A).'],
                ['Small sales', 'A bill is not needed for a sale below ₹200 to an unregistered buyer who does not ask for one. Make one bill for all such sales at the end of the day.'],
            ],
            'app' => ['In Apna Invoice', 'Set your registration to composition in company settings. Every bill then prints as a bill of supply with the declaration, and CMP-08 and GSTR-4 are prepared from the same bills.'],
            'faqs' => [
                ['Can a composition dealer issue a tax invoice?', 'No. A composition dealer cannot collect GST from customers, so the document is a bill of supply.'],
                ['Can a buyer claim input tax credit on a bill of supply?', 'No. There is no tax on it, so there is nothing to claim.'],
                ['Who can join the composition scheme?', 'Traders, manufacturers and restaurants with turnover up to ₹1.5 crore in the previous year, or ₹75 lakh in some special category states. For services the limit is ₹50 lakh.'],
                ['Is a bill of supply needed if I am not registered under GST?', 'No. An ordinary bill without a GSTIN or any tax is enough.'],
            ],
            'related' => ['pages.gst-invoice-format' => 'GST invoice format', 'feature:gstr-3b' => 'GSTR-3B and CMP-08', 'pages.cash-memo-format' => 'Cash memo format'],
        ],

        'quotation-format' => [
            'published' => '2026-12-25',
            'updated' => '2026-12-25',
            'nav' => 'Quotation format',
            'title' => 'Quotation format with GST',
            'card' => ['Quotation format', 'with GST.', 'What to include, a filled sample,', 'and terms that avoid disputes.'],
            'lead' => 'What a good quotation shows, how to state GST so there is no argument later, and a sample for an Indian business.',
            'description' => 'Quotation format with GST for Indian businesses: what to include, a filled sample, terms and conditions to add, and how to turn a quotation into an invoice.',
            'keywords' => 'quotation format, quotation format with GST, price quotation format, quotation sample India, quotation terms and conditions, estimate format, quotation letter format',
            'intro' => 'A quotation tells a customer what you will supply, at what price and on what terms. No law fixes its format, but a clear one gets a faster yes and prevents disputes over tax and delivery.',
            'sample' => ['Quotation', 'QT-0058', [['Number and date', 'QT-0058, 5 December 2026'], ['From', 'Sharma Electricals, Pune'], ['To', 'Deshmukh Residency, Pune'], ['Subject', 'Wiring and lights for 2 BHK flat'], ['Valid until', '4 January 2027']],
                ['Item', 'HSN or SAC', 'Quantity', 'Amount'], [['LED panel light 18 W', '9405', '24 Nos', '₹10,800'], ['Wiring work', '9954', '1 Job', '₹22,000']], 'Subtotal ₹32,800. GST 18% ₹5,904. Total ₹38,704.'],
            'tables' => [
                [
                    'title' => 'What to include in a quotation',
                    'head' => ['Field', 'What to write'],
                    'rows' => [
                        ['Number and date', 'So both sides can refer to the same offer'],
                        ['Customer', 'Name, address, and GSTIN if they have one'],
                        ['Items', 'Description, quantity, unit, rate and any discount'],
                        ['GST', 'The rate and the amount, or a clear line that GST is extra'],
                        ['Validity', 'The last date on which the price holds'],
                        ['Delivery', 'When, where, and who pays for transport'],
                        ['Payment', 'Advance, balance and due dates'],
                        ['Signature', 'Yours, with space for the customer to accept'],
                    ],
                ],
            ],
            'sections' => [
                ['Say how GST is charged', 'Write "GST included" or "GST extra at 18%" next to the total. A price without either is the most common cause of a dispute.'],
                ['Terms worth adding', 'Mention what is not included, how changes will be charged, the warranty, and what happens to the advance if the order is cancelled.'],
                ['When the customer agrees', 'Get a written yes, even on WhatsApp. Then make the tax invoice with its own number. The quotation itself is never reported in a GST return.'],
            ],
            'app' => ['In Apna Invoice', 'Make the quotation, send it on WhatsApp or by email, and convert it to a draft invoice when the customer agrees. Nothing is typed twice.'],
            'faqs' => [
                ['Is GST charged on a quotation?', 'No tax is due on a quotation. It only shows the GST that will be charged on the final invoice.'],
                ['What is the difference between a quotation and an estimate?', 'An estimate is a rough figure that may change. A quotation is a fixed price that holds until its validity date.'],
                ['How long should a quotation stay valid?', 'Between 15 and 30 days suits most businesses. Use a shorter time when the cost of material moves quickly, as with copper or steel.'],
                ['Do I need a GSTIN to send a quotation?', 'No. If you are not registered under GST, leave out the GSTIN and the tax.'],
            ],
            'related' => ['feature:quotations' => 'Quotation software', 'guide:proforma-invoice-format' => 'Proforma invoice format', 'pages.gst-calculator' => 'GST calculator'],
        ],
    ],
];
