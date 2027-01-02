<?php

/**
 * Content for the downloadable Apna Invoice manuals.
 *
 * Kept as data rather than markup so the same source can be rendered to PDF,
 * and later to an on-site HTML page, without the two drifting apart. Block
 * types understood by resources/views/manuals/_blocks.blade.php:
 *
 *   p     - a paragraph                      ['type' => 'p', 'text' => '...']
 *   list  - bullet points                    ['type' => 'list', 'items' => [...]]
 *   steps - a numbered sequence              ['type' => 'steps', 'items' => [...]]
 *   note  - a labelled callout               ['type' => 'note', 'label' => '...', 'text' => '...']
 *   table - a data table                     ['type' => 'table', 'head' => [...], 'rows' => [[...]]]
 *
 * Written in plain English for readers who use English as a second language:
 * short sentences, no idioms, and every GST term explained the first time it
 * appears. Devanagari is deliberately avoided - the PDF font (DejaVu Sans)
 * has no Devanagari glyphs and would render empty boxes.
 */
$billing = require __DIR__ . '/billing.php';

return [

    'version' => '1.3',
    'updated' => '2027-01-02',

    'quick_start' => [
        'title' => 'Quick start',
        'subtitle' => 'Your first GST invoice in five steps',
        'steps' => [
            [
                'title' => 'Create your account',
                'text' => 'Enter your name, mobile number, email and a password, or continue with Google. Type the 6-digit code we send to your email. No card required.',
            ],
            [
                'title' => 'Add your business',
                'text' => 'Enter the business name and state. If you have a GSTIN, type it and the state fills in from it. Logo, bank and UPI details can be added later.',
            ],
            [
                'title' => 'Add your customer',
                'text' => 'Name and state are enough. Add the GSTIN if the customer is registered. You can also add a customer from the invoice itself.',
            ],
            [
                'title' => 'Enter what you sold',
                'text' => 'Item, HSN or SAC code, quantity, rate and GST rate. Or press Speak the bill and say it. CGST and SGST, or IGST, are worked out for you.',
            ],
            [
                'title' => 'Issue and send',
                'text' => 'Press Save and issue, then Issue invoice. The bill gets its number. Send it on WhatsApp or email, or print it.',
            ],
        ],
        'footer' => 'Stuck at a step? Message us on WhatsApp and we will help you set up.',
    ],

    'chapters' => [

        [
            'title' => 'What Apna Invoice does',
            'blocks' => [
                ['type' => 'p', 'text' => 'Apna Invoice is GST billing software for Indian businesses. You enter what you sold and to whom. It works out the tax, numbers the bill and makes a PDF you can print or send on WhatsApp. The same entries then give you the payments due, the stock and the figures for your GST returns.'],
                ['type' => 'list', 'items' => [
                    'Sales: GST invoices, quotations, proforma invoices, delivery challans, credit notes and debit notes.',
                    'Payments: receipts, part payments, advances, TDS and a UPI QR code on the bill.',
                    'Purchases: supplier bills, expenses and cash memos, with the input tax credit.',
                    'Stock: goes down when you sell and up when you buy.',
                    'Bank reconciliation: your statement matched with your bills.',
                    'GST returns: GSTR-1 file for the portal, GSTR-2B match and GSTR-3B figures.',
                    'E-invoice and e-way bill files, for businesses that need them.',
                ]],
                ['type' => 'p', 'text' => 'What shopkeepers, traders and service businesses use it for most:'],
                ['type' => 'list', 'items' => [
                    'You can speak the bill in English or Hindi, and the form fills in.',
                    'You can go on billing when the internet is down.',
                    'You can record payments straight from the bank statement, PDF, Excel or CSV.',
                    'You see what to correct before you file, not after a notice.',
                    'One plan covers every feature, all your businesses and your team.',
                ]],
                ['type' => 'note', 'label' => 'Good to know', 'text' => 'You can start before you have a GST number. Leave the GSTIN field empty and add it when it comes. Only registered businesses may charge GST, so the form reminds you of this. Composition dealers get a bill of supply instead of a tax invoice.'],
            ],
        ],

        [
            'title' => 'Create your account',
            'blocks' => [
                ['type' => 'p', 'text' => 'Apna Invoice opens in the browser on a computer or a phone. No card required to sign up.'],
                ['type' => 'steps', 'items' => [
                    'Open apnainvoice.com and click Sign up for free.',
                    'Enter your name, mobile number, email and a password. The mobile number must be a 10-digit Indian number.',
                    'Tick the box to accept the Terms and policies, then click Create account.',
                    'We send a 6-digit code to your email. Type it in the box. It submits on its own once all six digits are in.',
                ]],
                ['type' => 'p', 'text' => 'You can also click Continue with Google. There is no password to set. We ask only for your mobile number.'],
                ['type' => 'note', 'label' => 'If the code does not arrive', 'text' => 'Check your Spam and Promotions folders first. The code can take up to a minute to arrive. You can ask for a new code after 30 seconds, up to 3 times. The code is valid for 10 minutes and you get 5 tries to enter it. If it still does not reach you, message us on WhatsApp and we will verify you by hand.'],
            ],
        ],

        [
            'title' => 'Set up your business',
            'blocks' => [
                ['type' => 'p', 'text' => 'After signing up you land on a short setup form. Only two things are needed to start billing.'],
                ['type' => 'steps', 'items' => [
                    'Business name: this prints at the top of every invoice as your letterhead.',
                    'State: this decides whether a sale is taxed as CGST plus SGST, or as IGST.',
                ]],
                ['type' => 'p', 'text' => 'Everything else sits under Add more details and can be filled in later from Company settings: your address, PAN, logo, bank account, UPI ID and invoice number format.'],
                ['type' => 'p', 'text' => 'If you have a GSTIN, type it in the box. Your state is selected automatically from the first two digits, which are the state code. The address fields then become required, because GST Rule 46 says a tax invoice must carry the supplier\'s registered address.'],
                ['type' => 'note', 'label' => 'GST rule', 'text' => 'A GSTIN is always stored and shown in capital letters. Type it in small letters if you like. The software converts it, everywhere in the app and on every PDF.'],
                ['type' => 'p', 'text' => 'By default your bills are numbered like INV/2026-27/0001. The number resets to 0001 on 1 April each year, which is the accepted practice for a financial year series under Rule 46(a). You can change the prefix in Company settings.'],
                ['type' => 'p', 'text' => 'If you add a UPI ID, a scan-and-pay QR code is printed on every invoice PDF automatically. Customers scan it with any UPI app and pay you directly. Bank name, account number and IFSC appear in the payment block on the bill.'],
            ],
        ],

        [
            'title' => 'Customers and items',
            'blocks' => [
                ['type' => 'p', 'text' => 'Save a customer once and reuse them on every future bill. Only name and state are required. The state matters because it decides the tax split. Address, phone and email are optional.'],
                ['type' => 'p', 'text' => 'Add a GSTIN only if your customer is GST-registered. That makes the sale B2B, which is reported separately in GSTR-1. Without a GSTIN the sale is treated as B2C.'],
                ['type' => 'note', 'label' => 'Faster way', 'text' => 'You do not have to leave the invoice screen to add a customer. Start typing a name in the customer box and choose add new. A small window opens, you fill in name and state, and you are back on the invoice.'],
                ['type' => 'p', 'text' => 'Each customer also has a ledger: a running statement of every bill raised to them and every payment received. You can download it as a PDF if they ask for an account statement.'],
                ['type' => 'p', 'text' => 'If your goods carry barcodes, scan the barcode into Item code or barcode when you save the product. On a new invoice, click the item box and scan. The product is added, the next line is ready, and scanning the same product again adds one more.'],
                ['type' => 'p', 'text' => 'Saving products is optional but saves typing. For anything you sell regularly, save it once with its name, HSN or SAC code, unit, price and GST rate. On future invoices, type the first few letters and the rest fills in. HSN codes are for goods and SAC codes are for services.'],
            ],
        ],

        [
            'title' => 'Make a GST invoice',
            'blocks' => [
                ['type' => 'p', 'text' => 'Press New at the top of any page and choose New invoice.'],
                ['type' => 'steps', 'items' => [
                    'Choose the customer. Start typing their name. The software reads their state from their record.',
                    'Check the dates. Invoice date defaults to today and due date to your usual payment terms, 15 days unless you change it.',
                    'Add your line items: description, HSN or SAC code, quantity, rate, discount if any, and the GST rate.',
                    'Watch the totals. Taxable value, tax and grand total update as you type.',
                    'Press Save and issue to give the bill its number, or Save draft to finish it later. A draft has no number and can be edited freely.',
                ]],
                ['type' => 'p', 'text' => 'The software compares your state with your customer\'s state to decide the tax:'],
                ['type' => 'table', 'head' => ['Situation', 'Tax applied', 'On ' . "\u{20B9}" . '10,000 at 18%'], 'rows' => [
                    ['Same state (Maharashtra to Maharashtra)', 'CGST + SGST', "\u{20B9}" . '900 + ' . "\u{20B9}" . '900'],
                    ['Different state (Maharashtra to Karnataka)', 'IGST', "\u{20B9}" . '1,800'],
                ]],
                ['type' => 'p', 'text' => 'The total tax is the same either way. Only the split changes, and it is decided for you.'],
                ['type' => 'note', 'label' => 'GST rule', 'text' => 'For goods, place of supply is normally where the goods are delivered. If you are shipping to a different address from the billing address, fill in the Ship to section. The consignee\'s state then drives the tax split, and you can record a consignee GSTIN there too.'],
            ],
        ],

        [
            'title' => 'Speak the bill',
            'blocks' => [
                ['type' => 'p', 'text' => 'If typing is slow, say the bill in one sentence. It works in English, and in Hindi.'],
                ['type' => 'steps', 'items' => [
                    'Press Speak the bill on the dashboard or the invoice list, and allow the microphone.',
                    'Say who bought, what, how many, the price and the GST rate.',
                    'Read what was heard. Correct a word if needed and press Make the bill.',
                    'The form opens filled in. Check it, then save. Nothing is saved before that.',
                ]],
                ['type' => 'table', 'head' => ['You say', 'The bill'], 'rows' => [
                    ['Sold 3 ceiling fans to Patil Constructions for 2,950 each with GST 18%', '3 fans at ' . "\u{20B9}" . '2,950, GST 18% added'],
                    ['Sharma Traders ko 5 kilo sugar 48 rupaye kilo ke hisab se diya hai, bill bana do', '5 kg sugar at ' . "\u{20B9}" . '48 for Sharma Traders'],
                    ['Bought 50 PVC pipes from Pune Pipes at 320 each plus 18% GST', 'Purchase invoice, 50 pipes at ' . "\u{20B9}" . '320'],
                ]],
                ['type' => 'p', 'text' => 'Quotations, purchase invoices and cash memos have the same button. Speaking works in Chrome, Edge and Safari. In another browser, type the sentence in the box.'],
            ],
        ],

        [
            'title' => 'Issue the invoice',
            'blocks' => [
                ['type' => 'p', 'text' => 'A draft is not a legal bill yet. To make it official, open it and click Issue. Three things happen at that moment: the invoice gets its permanent number from your series, the invoice is locked so amounts and items can no longer be edited, and the GST invoice PDF becomes available.'],
                ['type' => 'note', 'label' => 'Careful', 'text' => 'Once issued, an invoice cannot be edited or deleted. GST law does not allow you to change a bill you have already given a customer. If something is wrong, issue a credit note against it instead, or cancel it with a recorded reason.'],
                ['type' => 'table', 'head' => ['Status', 'Meaning'], 'rows' => [
                    ['Draft', 'Still being written. No number, fully editable, not a legal document.'],
                    ['Issued', 'Final and locked. Has a permanent number. Money not received yet.'],
                    ['Partly paid', 'Some payment received, some still outstanding.'],
                    ['Paid', 'Full amount received.'],
                    ['Cancelled', 'Cancelled with a reason. The number is retained and not reused.'],
                ]],
            ],
        ],

        [
            'title' => 'Share it and get paid',
            'blocks' => [
                ['type' => 'list', 'items' => [
                    'WhatsApp: opens WhatsApp with a ready message and the invoice link.',
                    'Email: sends the PDF to your customer\'s email address.',
                    'Public link: a secure link your customer can open without logging in. It works for 30 days.',
                    'Download PDF: save or print it. There is also a thermal-printer layout for counter sales.',
                ]],
                ['type' => 'p', 'text' => 'When money comes in, open the invoice and click Record payment. Enter the amount, the date and how it was paid. The invoice moves to Partly paid or Paid on its own, and a numbered payment receipt is created that you can send to the customer.'],
                ['type' => 'p', 'text' => 'Part payments are fully supported. Record each one as it arrives and the balance updates every time.'],
            ],
        ],

        [
            'title' => 'Quotations, credit notes and cash memos',
            'blocks' => [
                ['type' => 'p', 'text' => 'A quotation is a price offer, not a bill. No GST is due on it and it does not appear in your returns. Make one the same way as an invoice. If the customer accepts, open it and click Convert to invoice. All the line items carry across into a new draft invoice. A quotation can be converted only once, which prevents the same job being billed twice.'],
                ['type' => 'p', 'text' => 'A credit note reduces or cancels a sale you have already billed. Use one when goods come back, when you overcharged, or when a bill is cancelled after being issued. Open the invoice and choose Create credit note. You can credit the whole invoice or part of it, and the tax is reversed in the same proportion.'],
                ['type' => 'note', 'label' => 'GST rule', 'text' => 'Under Section 34 of the CGST Act, a credit note that reduces your tax must be declared in a return by 30 November following the end of the financial year of the original invoice, or the date of filing the annual return, whichever is earlier. After that you can still give a commercial credit, but the tax cannot be reversed. From 1 November 2026 a discount given after the sale no longer has to be agreed beforehand, but it needs this credit note and a registered buyer must reverse the input tax credit on it.'],
                ['type' => 'p', 'text' => 'If you billed too little, open the invoice and choose Issue debit note under More. Enter only the extra amount. It gets its own DN number and goes to GSTR-1 Table 9B against that invoice, or into Table 7 if it was a small B2C sale.'],
                ['type' => 'p', 'text' => 'Under Quotations you can also make a proforma invoice, to ask for payment before you supply, and a delivery challan, for goods that move without a sale such as job work or supply on approval. Each has its own number series, neither is taxed in your returns (list challan numbers in GSTR-1 Table 13 on the portal), and both can be converted to an invoice.'],
                ['type' => 'p', 'text' => 'For a bill you raise every month, such as rent or a retainer, open the issued invoice and use Repeat this invoice. A draft copy is made on each date. Check it and issue it; nothing is issued or sent on its own.'],
                ['type' => 'p', 'text' => 'For an over-the-counter sale, make a normal invoice and print it on a thermal printer if you like. A cash memo is different: it records a cash purchase where the seller gave you no bill. Find it under Purchases, then Cash memos.'],
            ],
        ],

        [
            'title' => 'Expenses and input tax credit',
            'blocks' => [
                ['type' => 'p', 'text' => 'Recording what you spend lets the software show your real profit and your input tax credit.'],
                ['type' => 'steps', 'items' => [
                    'Go to Purchases, then Expenses, and click New expense.',
                    'Enter the date, category, description and amount.',
                    'Enter the GST amount separately if the bill had GST on it.',
                    'Tick ITC eligible only if you can legally claim that credit.',
                ]],
                ['type' => 'note', 'label' => 'Careful', 'text' => 'Some expenses are blocked from input tax credit under Section 17(5), such as staff food and personal vehicles. Leave the ITC box unticked for those. Anything unticked is left out of your GSTR-3B credit figure.'],
            ],
        ],

        [
            'title' => 'Stock and inventory',
            'blocks' => [
                ['type' => 'p', 'text' => 'Stock is optional. Turn on Track stock on an item and enter the opening stock, the purchase price and the level at which you want to be told it is low. For many items, fill these columns in the Excel import.'],
                ['type' => 'table', 'head' => ['When you', 'Stock'], 'rows' => [
                    ['Issue an invoice', 'Goes down. A draft does not change it.'],
                    ['Cancel an invoice', 'Comes back.'],
                    ['Record a purchase invoice with the item', 'Goes up.'],
                    ['Find damage or a count difference', 'Press Stock next to the item and enter the quantity and reason.'],
                ]],
                ['type' => 'p', 'text' => 'Inventory, then Stock summary, shows opening, in, out, closing and value for any period, in Excel or PDF. Low items are listed on the dashboard.'],
            ],
        ],

        [
            'title' => 'Purchases, bank reconciliation and GST returns',
            'blocks' => [
                ['type' => 'p', 'text' => 'Enter supplier bills under Purchases, then Purchase invoices. Pick the vendor, type their bill number and date, and the items and GST as printed. The credit goes to GSTR-3B. If a supplier sends a credit or debit note, add it on that purchase invoice. When you pay a supplier, record it there too, and the vendor ledger stays right.'],
                ['type' => 'p', 'text' => 'Under Banking, upload your bank statement as PDF, Excel or CSV, as your bank gives it. If the PDF opens with a password, type it while uploading. Each line is matched to a payment, a bill or an expense. When money came in for an open invoice, or went out for an open purchase invoice, the bill is shown on the line: press Record receipt or Record payment and the bill is updated. For any other money in, choose what it is: link it to an invoice, create the invoice, record a customer advance or add it as other income. For any other money out, add it as an expense, link it to a purchase invoice, add the purchase invoice or create a cash memo. Ignore a line you do not want in the books.'],
                ['type' => 'p', 'text' => 'To enter many at once, press Add expenses and income on the bank page. Bank charges, rent, salary, fuel, interest and similar lines are recognised from the bank\'s wording and ticked. Check the type of each line and press Record ticked lines. What you choose for a party is remembered for the next statement.'],
                ['type' => 'steps', 'items' => [
                    'Open GST returns, then Filing centre, and pick the month or quarter.',
                    'Read Before you file. It lists drafts, missing HSN codes and anything else to fix first.',
                    'Open GSTR-1 and download the JSON file. Upload it on the GST portal and file.',
                    'Open GSTR-2B match and upload the 2B file from the portal. It shows which supplier bills the portal has.',
                    'Open GSTR-3B. It shows the tax to pay in the layout of the portal form. Fill the portal form from it and pay.',
                    'Back in the Filing centre, mark each return as filed with its ARN.',
                ]],
                ['type' => 'note', 'label' => 'E-invoice', 'text' => 'Above 5 crore turnover, B2B invoices need an IRN. Turn on e-invoicing in Company settings. On an issued invoice, download the e-invoice file, upload it on the e-invoice portal, and record the IRN and signed QR it gives back. E-way bills work the same way on the e-way bill portal. From 1 January 2027, e-invoicing also covers your own invoices for reverse charge purchases from unregistered persons and for import of services. Make those on the e-invoice portal.'],
            ],
        ],

        [
            'title' => 'Reports for your CA',
            'blocks' => [
                ['type' => 'p', 'text' => 'Everything your accountant needs sits under Reports and GST returns in the menu. Every report downloads as Excel, CSV or PDF. GSTR-1 also downloads as a JSON file you upload on the GST portal.'],
                ['type' => 'table', 'head' => ['Report', 'What it shows', 'When to use it'], 'rows' => [
                    ['GSTR-1', 'Every issued invoice for a period, split into B2B and B2C, with place of supply and an HSN summary.', 'Monthly or quarterly filing of outward supplies.'],
                    ['GSTR-3B', 'Outward supplies net of credit notes, input tax credit, and net GST payable.', 'Monthly summary return.'],
                    ['Day book', 'Every bill, receipt, payment and expense of a day, with total money in and out.', 'Closing the counter in the evening.'],
                    ['Receivables aging', 'Pending payments from customers, in 0-30, 31-60, 61-90 and 90+ day buckets.', 'Following up on overdue payments.'],
                    ['Profit and loss', 'Income minus expenses for the period, excluding GST.', 'Checking whether you are making money.'],
                    ['Expenses', 'All spending by category with GST input separated.', 'Books and ITC checks.'],
                ]],
                ['type' => 'note', 'label' => 'Good to know', 'text' => 'Reports run on the period you choose, and both the first and last day of that period are included. Billing on the last day of the month is normal in India, and those invoices are counted.'],
            ],
        ],

        [
            'title' => 'Give your staff and CA access',
            'blocks' => [
                ['type' => 'p', 'text' => 'Under Settings, then Team, type a person\'s email, pick a role and press Send invitation. Each person signs in with their own account, so nobody shares a password.'],
                ['type' => 'table', 'head' => ['Role', 'What they can do'], 'rows' => [
                    ['Admin', 'Everything, except managing the team, backups and deleting the business.'],
                    ['Accountant / CA', 'Sales, purchases, expenses, GST returns, banking and reports.'],
                    ['Billing staff', 'Quotations, invoices, payments, customers and items. Cannot see purchases, accounts or GST.'],
                ]],
            ],
        ],

        [
            'title' => 'More than one business, and backups',
            'blocks' => [
                ['type' => 'p', 'text' => 'If you run several firms, each with its own GSTIN, you can keep them all in one login. Add each one under Companies. The business you are working in is shown at the top of the screen. Click its name to switch. Every invoice, customer, product and report belongs to the active business only, so figures never mix between firms.'],
                ['type' => 'p', 'text' => 'Under Settings, then Backups, you can download a ZIP file containing CSV copies of your invoices, customers, products and payments. A backup can also come to your email every week.'],
                ['type' => 'note', 'label' => 'Tip', 'text' => 'Take a backup at the end of every financial year and keep the ZIP somewhere safe. It is a plain CSV file that any accountant or spreadsheet can read, even years later.'],
            ],
        ],

        [
            'title' => 'Billing without internet',
            'blocks' => [
                ['type' => 'p', 'text' => 'You can go on billing without internet, on a computer or a phone, once you have signed in on that device. The main pages open as they were when last seen, with a line on top that says so.'],
                ['type' => 'steps', 'items' => [
                    'Make the invoice as usual and press Save and issue. It is saved on the device.',
                    'If the customer is waiting, press Print estimate for a slip with the items and the total.',
                    'When the internet is back, open Apna Invoice. The invoice is sent, gets its number and is issued.',
                ]],
                ['type' => 'p', 'text' => 'Quotations, customers, items, expenses, cash memos, purchases and payments work the same way. The yellow line on top shows how many entries are waiting. If one is refused, it says why, and you can open and correct it.'],
                ['type' => 'note', 'label' => 'Good to know', 'text' => 'Waiting entries are only on that device. Do not clear the browser data or remove the app before they are sent. Editing an issued bill, PDFs, GST returns and reports not opened before need internet.'],
            ],
        ],

        [
            'title' => 'Subscription',
            'blocks' => [
                ['type' => 'p', 'text' => 'Your first ' . $billing['included_invoices'] . ' issued invoices and ' . $billing['included_quotations'] . ' quotations come with your account, with every feature open. After that the subscription is ₹' . $billing['price'] . ' a month, GST included. ' . $billing['yearly_text'] . ' It covers all your businesses and your team.'],
                ['type' => 'steps', 'items' => [
                    'Open Subscription in the menu.',
                    'Choose the monthly or the yearly plan.',
                    ...($billing['pay_by'] !== 'by UPI'
                        ? ['Press Pay now and pay ' . $billing['pay_by'] . '.', 'The subscription starts at once. The invoice for your payment comes by email and is on the same page.']
                        : ['Scan the QR code with any UPI app and pay.', 'Type the 12-digit UPI reference number from your UPI app and send it. You can go on billing while we check the payment.']),
                ]],
                ['type' => 'note', 'label' => 'Good to know', 'text' => 'The subscription does not renew by itself. If it ends, your drafts, old invoices, reports, returns and downloads stay open. Only new invoices and quotations wait. The Subscription page shows the date your account is covered until.'],
            ],
        ],

        [
            'title' => 'Quick reference',
            'blocks' => [
                ['type' => 'table', 'head' => ['Your situation', 'Make this'], 'rows' => [
                    ['Normal sale, you are GST-registered', 'Tax invoice'],
                    ['You are a composition dealer', 'Bill of supply'],
                    ['Customer wants a price first', 'Quotation'],
                    ['Goods returned or you overcharged', 'Credit note'],
                    ['You billed too little', 'Debit note'],
                    ['Customer pays before you supply', 'Proforma invoice'],
                    ['Goods go out without a sale', 'Delivery challan'],
                    ['Customer paid before the invoice', 'Advance received, which creates a receipt voucher'],
                    ['You bought something and got a bill', 'Purchase invoice'],
                    ['You paid cash and the seller gave no bill', 'Cash memo'],
                    ['Money received against a bill', 'Record payment, which creates a receipt'],
                ]],
                ['type' => 'table', 'head' => ['Word', 'Plain meaning'], 'rows' => [
                    ['GSTIN', 'Your 15-character GST registration number.'],
                    ['HSN / SAC', 'Standard code for what you sell. HSN for goods, SAC for services.'],
                    ['CGST / SGST', 'The two halves of tax on a sale inside your own state.'],
                    ['IGST', 'Single tax on a sale to another state.'],
                    ['Place of supply', 'The state that decides which tax applies.'],
                    ['Taxable value', 'The amount before GST is added.'],
                    ['ITC', 'Input tax credit: GST you paid on purchases and can set off.'],
                    ['Outstanding', 'Money billed but not yet received.'],
                    ['Receivables aging', 'A list of unpaid bills grouped by how late they are.'],
                ]],
                ['type' => 'note', 'label' => 'Please note', 'text' => 'Apna Invoice prepares the documents and summaries your filing needs. You or your CA file them on the GST portal and decide what to claim.'],
            ],
        ],
    ],
];
