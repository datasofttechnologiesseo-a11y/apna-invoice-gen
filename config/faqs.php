<?php

/*
|--------------------------------------------------------------------------
| Frequently asked questions (single source of truth)
|--------------------------------------------------------------------------
| 'groups' is the full FAQ, rendered on /faq in sections with FAQPage
| JSON-LD built from every question. 'general' is the short list the home
| page shows; it is picked from the groups by key below, so the home page
| and /faq can never quote different answers for the same question.
|
| Answers are plain text (they also go into JSON-LD). Only claim what the
| product does today; for anything not available, say so and name the
| government route where there is one.
*/

// Read here directly: config() is not ready while config files load.
$billing = require __DIR__ . '/billing.php';

$groups = [
    [
        'id' => 'getting-started',
        'title' => 'Getting started',
        'items' => [
            'card' => [
                'q' => 'Do I need a card to sign up?',
                'a' => 'No. Registration costs nothing and asks for no card. Your first ' . $billing['included_invoices'] . ' invoices and ' . $billing['included_quotations'] . ' quotations are included, with every feature.',
            ],
            'price' => [
                'q' => 'What does it cost?',
                'a' => 'After your first ' . $billing['included_invoices'] . ' invoices and ' . $billing['included_quotations'] . ' quotations it is ₹' . $billing['price'] . ' a month including GST, paid ' . $billing['pay_by'] . '. That covers every feature, all your businesses and your whole team. There is no auto-debit: you pay when you want to continue.',
            ],
            'plan-ends' => [
                'q' => 'What happens to my data if I do not pay?',
                'a' => 'It stays yours. You can still sign in, save draft invoices, and see and download every invoice, report and backup. Only new invoices and quotations wait until you take the plan.',
            ],
            'gstin' => [
                'q' => 'Do I need a GSTIN to use it?',
                'a' => 'No. You can start with your business name and state, and add GSTIN, PAN, address, logo and bank details later. If you are registered, add your GSTIN before you bill so it prints on your invoices.',
            ],
            'signup' => [
                'q' => 'What do I need to sign up?',
                'a' => 'Continue with Google, or sign up with your name, mobile number, email and a password and confirm the one-time code sent to your email. Then add your business name and state, and your first customer if you have one handy. Your first invoice opens with that customer already filled in.',
            ],
            'switch' => [
                'q' => 'I keep my accounts in Excel or another software. Can I switch?',
                'a' => 'Yes. Import your customers, items and vendors from an Excel sheet, and keep your own invoice number series if you already have one. You can download all your data again at any time.',
            ],
            'referral' => [
                'q' => 'What do I get for referring a friend?',
                'a' => 'Share your referral code from your account. Once ' . $billing['referral_friends'] . ' friends have signed up with it and each has issued their first invoice, you get 1 month of the plan at no charge. The next ' . $billing['referral_friends'] . ' give you another month.',
            ],
        ],
    ],
    [
        'id' => 'invoices-and-gst',
        'title' => 'Invoices and GST',
        'items' => [
            'interstate' => [
                'q' => 'Can I bill a customer in another state?',
                'a' => 'Yes. GST follows the place of supply: CGST and SGST within your state, IGST when the customer is in another state. A wholesaler in Surat billing a business in Bengaluru charges IGST, and the same bill to one in Vadodara gets CGST and SGST.',
            ],
            'rates' => [
                'q' => 'Which GST rates can I use?',
                'a' => '0%, 0.1%, 0.25%, 1%, 1.5%, 3%, 5%, 6%, 7.5%, 12%, 18%, 28% and 40%. Most goods and services are at 5% or 18% now. 12% remains for bricks and roofing tiles, and 28% is for older bills. You choose the rate on each line, and for a saved item it fills in when you pick the item.',
            ],
            'hsn' => [
                'q' => 'Where do I find the HSN or SAC code?',
                'a' => 'Every line has an HSN/SAC field with a Find code link. It opens the official search on the GST portal, where you can look up the code and then type it in.',
            ],
            'composition' => [
                'q' => 'I am a composition dealer. Can I use it?',
                'a' => 'Yes. A composition dealer issues a bill of supply, not a tax invoice, and Apna Invoice makes it with the declaration the law requires.',
            ],
            'counter' => [
                'q' => 'Can I bill walk-in customers at the counter?',
                'a' => 'Yes. Choose a walk-in customer for B2C sales and print the bill on 80 mm thermal paper, as retail and restaurant counters do. The full-page PDF is there as well.',
            ],
            'numbering' => [
                'q' => 'How are invoice numbers set?',
                'a' => 'By financial year, such as SE/26-27/0001, or in your own series. Numbers stay within the 16 characters allowed by Rule 46(b), and a number is fixed only when you issue the invoice, so there are no gaps or duplicates.',
            ],
            'cancel' => [
                'q' => 'Can I cancel or delete an invoice?',
                'a' => 'Only drafts can be deleted. An unpaid issued invoice can be cancelled with a reason; its number stays on record for GSTR-1 Table 13, and you are warned if that month\'s GSTR-1 is probably filed already. A paid invoice is corrected with a credit note.',
            ],
            'credit-note' => [
                'q' => 'How do I correct an invoice or take back goods?',
                'a' => 'Raise a credit note against the invoice under Section 34. The time limit for it is tracked, and for a sales return you can put the goods back into stock. From 1 November 2026 a discount given after the sale also goes on a credit note without an earlier agreement, provided a registered buyer reverses the input tax credit on it.',
            ],
            'einvoice' => [
                'q' => 'Does it generate e-invoices (IRN) or e-way bills?',
                'a' => 'It makes the upload files. For an e-invoice, download the JSON from the invoice and upload it on the e-invoice portal (einvoice1.gst.gov.in); bring the IRN back and it prints on the invoice with its QR code. For an e-way bill, upload the JSON on ewaybillgst.gov.in and type the e-way bill number on the invoice. Both are generated by the government portals with your own login.',
            ],
            'export' => [
                'q' => 'Can I make export or SEZ invoices?',
                'a' => 'Yes, under LUT or with IGST, with the port code and shipping bill details. The invoice is billed in rupees. Reverse charge invoices and a separate ship-to address are also supported.',
            ],
            'quotation' => [
                'q' => 'Can I send a quotation first?',
                'a' => 'Yes. Quotations have their own number series, and once the customer agrees you convert it to a draft invoice without retyping. Proforma invoices and delivery challans work the same way.',
            ],
        ],
    ],
    [
        'id' => 'payments-and-sharing',
        'title' => 'Payments and sharing',
        'items' => [
            'whatsapp' => [
                'q' => 'How do I send an invoice on WhatsApp?',
                'a' => 'Tap WhatsApp on the invoice and it opens with a ready message and the invoice link. If the customer has no mobile number saved, type it on the invoice page. You can also email the PDF or copy a link that works for 30 days.',
            ],
            'upi' => [
                'q' => 'Can customers pay me by UPI?',
                'a' => 'Yes. Add your UPI ID and your invoices carry a UPI QR code. The customer scans it in any UPI app and pays the balance due.',
            ],
            'part-payment' => [
                'q' => 'Can I record part payments and TDS?',
                'a' => 'Yes. Record each part payment as it comes in, with TDS if the customer deducted it. Each one gets a numbered receipt, and the invoice shows the balance still due.',
            ],
            'duplicate-payment' => [
                'q' => 'What happens if I enter a payment twice?',
                'a' => 'Apna Invoice stops it. A double tap on save records one payment, a second entry with the same UTR or cheque number is refused, and a payment can never be more than the balance due.',
            ],
            'payment-terms' => [
                'q' => 'How is the due date set?',
                'a' => 'New invoices are due 15 days after the invoice date. You can change the usual terms for your business, give a customer its own credit period, or pick other terms on any invoice.',
            ],
            'refund' => [
                'q' => 'How do I record a refund to a customer?',
                'a' => 'When a credit note is more than what was left to pay, the invoice shows the refund due. Record the amount you pay back and a refund voucher is issued. The invoice, the customer ledger and your cash received all show it.',
            ],
            'advance' => [
                'q' => 'A customer paid before I made the invoice. How do I record it?',
                'a' => 'Record it under Advances received. A receipt voucher is issued and, for services, the GST on it is reported in GSTR-1 Table 11. When you issue the invoice, set the advance against it from the invoice page.',
            ],
            'supplier-note' => [
                'q' => 'My supplier sent a credit note. Where do I enter it?',
                'a' => 'Open the purchase invoice it relates to and add the credit or debit note there. What you owe the supplier, your input tax credit and the P&L all adjust.',
            ],
            'exempt' => [
                'q' => 'I sell some exempt goods. Is that handled?',
                'a' => 'Yes. Set the item as Nil rated, Exempt or Non-GST. Those sales go to GSTR-1 Table 8 and GSTR-3B 3.1(c) or 3.1(e), and the GSTR-3B page works out the Rule 42 reversal on common credit.',
            ],
            'reminders' => [
                'q' => 'Does it send payment reminders?',
                'a' => 'Yes. Email reminders go out on their own after the due date, and you can send a WhatsApp reminder in one tap. On a phone, the SMS button opens a ready message too.',
            ],
        ],
    ],
    [
        'id' => 'purchases-stock-bank',
        'title' => 'Purchases, stock and bank',
        'items' => [
            'purchases' => [
                'q' => 'Can I enter purchase invoices and claim input tax credit?',
                'a' => 'Yes. Enter the supplier bill with items and GST, and the supplier\'s state is read from their GSTIN. Eligible credit goes to GSTR-3B, blocked credit under Section 17(5) stays out, and under Rule 37 credit is reversed when a supplier stays unpaid for 180 days and claimed again once you pay.',
            ],
            'cash-memo' => [
                'q' => 'How do I record a cash purchase with no bill?',
                'a' => 'Make a cash memo. It records the purchase in your own books when the seller gives no bill. Rent, salaries, electricity and other costs go in as expenses by category.',
            ],
            'stock' => [
                'q' => 'Does it keep track of stock?',
                'a' => 'Yes, for the items where you switch it on. Issued invoices reduce stock, purchases add to it, and cancellations and returns put it back. Items below their low-stock level show on the dashboard.',
            ],
            'bank' => [
                'q' => 'Can I match my bank statement?',
                'a' => 'Yes. Download the statement from net banking as PDF, Excel or CSV, from HDFC, SBI, ICICI, Axis or any other bank, and upload it. Each line is matched with a receipt, supplier payment or expense of the same amount. Money received for an open invoice, or paid for an open purchase invoice, is recorded on that bill in one click, dated the bank date.',
            ],
        ],
    ],
    [
        'id' => 'gst-returns',
        'title' => 'GST returns',
        'items' => [
            'gstr1' => [
                'q' => 'Can I file GSTR-1 from Apna Invoice?',
                'a' => 'Filing is done on the GST portal by you or your CA, with your own login. Apna Invoice prepares the GSTR-1 tables from your invoices (a few rare ones, such as deemed exports, are entered on the portal) and gives you a JSON file to upload on the portal, plus an Excel file for the offline tool. The filing centre lists what to check first and links to the portal.',
            ],
            'gstr3b' => [
                'q' => 'Does it work out GSTR-3B?',
                'a' => 'Yes. Tables 3.1, 4, 5 and 6.1 are filled from your sales and purchases to the paisa, with input tax credit set off in the Rule 88A order, Rule 37 reversals in the right month and unused credit carried to the next month. If you have uploaded GSTR-2B, it also shows the credit 2B confirms. You then file it on the GST portal, by the 20th for monthly filers.',
            ],
            'gstr2b' => [
                'q' => 'How do I check my purchases against GSTR-2B?',
                'a' => 'Download GSTR-2B from the GST portal and upload it in Apna Invoice. Each supplier bill shows as matched, mismatched, missing or not yet in 2B, so you can follow up with the supplier before you claim credit.',
            ],
            'qrmp' => [
                'q' => 'I file quarterly under QRMP. Does it work for me?',
                'a' => 'Yes. For the first two months of a quarter you get the IFF file for your B2B invoices and the PMT-06 cash to pay by the 25th. The quarterly GSTR-1 then leaves out the invoices IFF already sent. Due dates show on the dashboard, including the 22nd or 24th for quarterly GSTR-3B depending on your state.',
            ],
            'composition-returns' => [
                'q' => 'I am on the composition scheme. Which returns does it prepare?',
                'a' => 'CMP-08 every quarter, at the Rule 7 rate for your category (1% for traders and manufacturers, 5% for restaurants, 6% for services under Section 10(2A)), and GSTR-4 for the year. Choose your category in company settings.',
            ],
            'gstr9' => [
                'q' => 'Does it help with the annual return?',
                'a' => 'Yes. GSTR-9 Tables 4 to 9 and the HSN summary in Table 17 are worked out from the same figures as the year\'s GSTR-1 and GSTR-3B, so they agree with what you filed. GSTR-9 is due by 31 December and is optional up to ₹2 crore turnover.',
            ],
            'filed-record' => [
                'q' => 'Can I keep a record of what I have filed?',
                'a' => 'Yes. After filing on the portal, mark the return as filed with the date and ARN. If an invoice in that period changes later, the filing centre tells you the difference to report in the next return.',
            ],
            'ca' => [
                'q' => 'Can my CA see my books?',
                'a' => 'Yes. Add your CA to your team with the Accountant/CA role. They see your books and can download the reports and return files they need.',
            ],
            'accounting-export' => [
                'q' => 'Can my CA import my books into their accounting software?',
                'a' => 'Yes, for sales. Under Reports, Profit and loss, pick the period and download the accounting XML: it has your customers and sales ledgers, and the invoices, credit and debit notes and receipts. Your CA imports the file as transactions in their desktop accounting software. Purchases are not in it yet; the purchase register downloads in Excel for your CA.',
            ],
        ],
    ],
    [
        'id' => 'account-data-support',
        'title' => 'Account, data and support',
        'items' => [
            'one-place' => [
                'q' => 'Can I use one login on two computers or two phones?',
                'a' => 'Not at the same time. One email works on one computer and one phone. If you sign in on another computer or phone, the earlier one is signed out. Nothing is lost, and you can sign in there again. For staff or your CA, add them under Team so each has their own login.',
            ],
            'offline' => [
                'q' => 'Does it work without internet?',
                'a' => 'Yes, on a computer and on a phone, once you have signed in on that device with internet. Your main pages open, and you can make invoices, quotations, customers, items, expenses, purchases and payments. They stay on the device and are sent when the internet is back and Apna Invoice is open. An invoice gets its number at that time, so give the customer an estimate till then. Editing old bills, PDFs and GST returns need internet.',
            ],
            'phone' => [
                'q' => 'Can I use it on my phone?',
                'a' => 'Yes. It works in any browser on a phone or computer, with the same account.'
                    . ' One login works on one computer and one phone at a time. To keep it on your home screen, tap Install app in the menu, or on iPhone tap Share and then Add to Home Screen.',
            ],
            'play-store' => [
                'q' => 'How do I install the app on my phone or computer?',
                'a' => 'Open apnainvoice.com and press Install app in the menu. It then opens from your home screen or desktop like any other app, with the same account everywhere. On an iPhone, open the site in Safari, tap Share and choose Add to Home Screen.',
            ],
            'hindi' => [
                'q' => 'Is it available in Hindi?',
                'a' => 'The screens are in simple English. You can speak a bill in Hindi typed in English letters, for example "Sharma Traders ko 5 kilo sugar 48 rupaye kilo ke hisab se diya hai, bill bana do", and the form fills itself in.',
            ],
            'multi-business' => [
                'q' => 'Can I run more than one business or GSTIN?',
                'a' => 'Yes. Add several businesses under one login and switch between them. Each one keeps its own invoices, customers and returns.',
            ],
            'staff' => [
                'q' => 'Can my staff make bills from their own login?',
                'a' => 'Yes. Give them the Billing staff role, keep Admin for yourself and Accountant/CA for your CA. The activity log shows who did what.',
            ],
            'data' => [
                'q' => 'Is my data safe? Can I download it?',
                'a' => 'Only the people you add to your team can open your books, and the activity log shows who changed what. You can download a full backup at any time or get one by email every week, and a books lock stops changes to years you have closed.',
            ],
            'recurring' => [
                'q' => 'Can I set up recurring invoices?',
                'a' => 'Yes. Open an issued invoice and use Repeat this invoice: pick every week, month, quarter or year and the first date. A draft copy is made on each date for you to check and issue; nothing is issued or sent on its own. All schedules are under Invoices, Recurring.',
            ],
            'help' => [
                'q' => 'Where can I get help?',
                'a' => 'Use the help page inside the app, or download the handbook and quick-start guide as PDF. For anything else, message us on WhatsApp, call or email; the details are on the contact page.',
            ],
        ],
    ],
];

// The nine questions the home page shows, in this order.
$homeKeys = ['card', 'gstin', 'interstate', 'gstr1', 'einvoice', 'offline', 'phone', 'ca', 'data'];

$byKey = [];
foreach ($groups as $group) {
    $byKey += $group['items'];
}

return [

    'general' => array_map(fn ($key) => $byKey[$key], $homeKeys),

    'groups' => array_map(function ($group) {
        $group['items'] = array_values($group['items']);

        return $group;
    }, $groups),

];
