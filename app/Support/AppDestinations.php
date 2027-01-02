<?php

namespace App\Support;

/**
 * Pages and actions the top search can take you to: type "gstr", "bank" or
 * "add customer" and go straight there. Keywords include the words people
 * actually use for things (bill, udhaar, kharcha, maal), not only our labels.
 * A team member only sees what their role opens.
 */
class AppDestinations
{
    /**
     * '#' in the params is the part of the page to open at.
     *
     * @return list<array{label: string, group: string, url: string, keywords: string, quick: bool, kind: string}>
     */
    public static function forCurrentUser(): array
    {
        // [label, group, route, params, keywords, show when the box is empty]
        $all = [
            ['New invoice', 'Create', 'invoices.create', [], 'new bill sale gst tax invoice create make add banao banaye naya बिल बनाएं', true],
            ['Speak the bill', 'Create', 'invoices.create', ['speak' => 1], 'voice mic bolkar bill boliye awaaz speech dictate', true],
            ['New quotation', 'Create', 'quotations.create', [], 'new quote estimate', false],
            ['New proforma invoice', 'Create', 'quotations.create', ['type' => 'proforma'], 'new proforma pi advance', false],
            ['New delivery challan', 'Create', 'quotations.create', ['type' => 'challan'], 'new delivery challan dc job work approval', false],
            ['New purchase invoice', 'Create', 'purchases.create', [], 'new purchase bill supplier vendor itc', false],
            ['New expense', 'Create', 'finance.expenses.create', [], 'new expense kharcha cost rent salary', false],
            ['New cash memo', 'Create', 'finance.cash-memos.create', [], 'new cash purchase voucher', false],
            ['New customer', 'Create', 'customers.create', [], 'new add customer party client buyer grahak ग्राहक', true],
            ['New vendor', 'Create', 'vendors.create', [], 'new add vendor supplier party', false],
            ['New item', 'Create', 'products.create', [], 'new add product service item hsn sac maal', false],
            ['Upload bank statement', 'Create', 'bank.index', [], 'bank statement reconcile upload', false],
            ['Upload GSTR-2B', 'Create', 'finance.gstr2b', [], 'gstr-2b 2b itc upload match', false],

            ['Dashboard', 'Go to', 'dashboard', [], 'home overview', false],
            ['Invoices', 'Sales', 'invoices.index', [], 'bills sales list invoice bikri बिल', false],
            ['Quotations', 'Sales', 'quotations.index', [], 'quotes estimates proforma', false],
            ['Credit notes', 'Sales', 'reports.show', ['report' => 'credit-notes'], 'credit note sales return refund wapas', false],
            ['Recurring invoices', 'Sales', 'recurring-invoices.index', [], 'recurring repeat monthly rent retainer subscription amc', false],
            ['Payments received', 'Sales', 'reports.show', ['report' => 'receipts'], 'receipts collections payment received tds deducted paisa jama', false],
            ['Advances received', 'Sales', 'advances.index', [], 'advance receipt voucher token money booking amount table 11', false],
            ['Purchase invoices', 'Purchases', 'purchases.index', [], 'purchase bills supplier', false],
            ['Payments made', 'Purchases', 'reports.show', ['report' => 'vendor-payments'], 'supplier payments paid', false],
            ['Other income', 'Reports', 'finance.other-income.index', [], 'other income interest capital loan received refund deposit partner money in आय', false],
            ['Expenses', 'Purchases', 'finance.expenses', [], 'expenses kharcha costs spending खर्चा', false],
            ['Cash memos', 'Purchases', 'finance.cash-memos.index', [], 'cash memo purchase voucher', false],
            ['Customers', 'Parties', 'customers.index', [], 'customers party clients buyers khata bahi ledger grahak ग्राहक', false],
            ['Vendors', 'Parties', 'vendors.index', [], 'vendors suppliers', false],
            ['Items', 'Inventory', 'products.index', [], 'items products services maal hsn sac', false],
            ['Stock summary', 'Inventory', 'reports.show', ['report' => 'stock-summary'], 'stock inventory godown low stock maal quantity स्टॉक', false],
            ['Bank reconciliation', 'Banking', 'bank.index', [], 'bank reconciliation statement match', false],
            ['Expenses and income from the bank', 'Banking', 'bank.sort', [], 'bank statement expenses income automatic record all charges rent salary kharcha', false],
            ['GST filing centre', 'GST returns', 'finance.returns', [], 'gst return filing centre file due date arn iff pmt-06 cmp-08 composition qrmp portal', true],
            ['GSTR-1', 'GST returns', 'finance.gstr1', [], 'gstr-1 gstr1 outward sales return json portal file iff', false],
            ['GSTR-2B match', 'GST returns', 'finance.gstr2b', [], 'gstr-2b gstr2b itc purchase match reconcile', false],
            ['GSTR-3B', 'GST returns', 'finance.gstr3b', [], 'gstr-3b gstr3b tax payable challan pmt-06', false],
            ['Annual return', 'GST returns', 'finance.returns.annual', [], 'gstr-9 gstr9 annual return gstr-4 gstr4 yearly', false],
            ['E-invoices', 'GST returns', 'finance.einvoices', [], 'e-invoice einvoice irn irp qr', false],
            ['HSN summary', 'GST returns', 'reports.show', ['report' => 'hsn-summary'], 'hsn sac summary table 12', false],
            ['Profit & loss', 'Reports', 'finance.index', [], 'profit loss p&l pnl hisaab income munafa', false],
            ['Day book', 'Reports', 'reports.show', ['report' => 'day-book'], 'day book daily roznamcha cash today sales collection closing', false],
            ['Receivables aging', 'Reports', 'finance.aging', [], 'receivables outstanding dues udhaar udhar unpaid pending baki who owes collection aging उधार', true],
            ['Payables aging', 'Reports', 'reports.show', ['report' => 'payables-aging'], 'payables dues suppliers aging', false],
            ['All reports', 'Reports', 'reports.index', [], 'reports registers sales register purchase register excel export', false],
            ['Company settings', 'Settings', 'company.edit', [], 'company business gstin pan logo signature bank upi invoice number prefix address', false],
            ['Team', 'Settings', 'team.index', [], 'team staff accountant ca users invite access', false],
            ['All settings', 'Settings', 'settings.index', [], 'settings preferences profile', false],
            ['Backups', 'Settings', 'backup.index', [], 'backup download data export', false],
            ['Import from Excel', 'Settings', 'imports.show', ['type' => 'customers'], 'import excel upload customers items vendors', false],
            ['Activity log', 'Settings', 'profile.activity', [], 'activity audit log history changes', false],
            ['Subscription', 'Settings', 'plan.index', [], 'plan and billing subscribe billing pay renew upi price monthly', false],
            ['Refer a friend', 'Settings', 'referrals.index', [], 'refer referral code month reward', false],
            // Things people come to change, each opened at its own section.
            ['Add your logo and signature', 'Settings', 'company.edit', ['#' => 'logo'], 'logo signature stamp seal image letterhead upload photo', false],
            ['Change invoice number or prefix', 'Settings', 'company.edit', ['#' => 'numbering'], 'invoice numbering series prefix start number bill number financial year', false],
            ['Add bank account and UPI QR', 'Settings', 'company.edit', ['#' => 'bank-upi'], 'bank account ifsc upi id qr code payment scan gpay phonepe paytm', false],
            ['Terms, due days and bill defaults', 'Settings', 'company.edit', ['#' => 'defaults'], 'terms conditions notes declaration due date default jurisdiction', false],
            ['Turn on e-invoicing', 'Settings', 'company.edit', ['#' => 'einvoicing'], 'e-invoice einvoice irn setting', false],
            ['LUT, exports and SEZ', 'Settings', 'company.edit', ['#' => 'exports'], 'lut export sez bond foreign without tax arn', false],
            ['Lock books', 'Settings', 'company.edit', ['#' => 'books-lock'], 'lock books period close stop changes date', false],
            ['Bill design and colours', 'Settings', 'invoices.templates', [], 'template style design format theme colour color invoice look pdf', false],
            ['Switch or add a business', 'Settings', 'companies.index', [], 'firm company business multiple second add switch change', false],
            ['Password and profile', 'Settings', 'profile.edit', [], 'password change email mobile name account profile delete account', false],
            ['Import items from Excel', 'Settings', 'imports.show', ['type' => 'products'], 'import excel csv upload items products stock opening', false],
            ['Download data for your CA', 'Reports', 'reports.index', [], 'ca accountant excel xml export vouchers tax data', false],

            ['Watch the tutorial video', 'Help', 'help', ['#' => 'video'], 'tutorial video youtube hindi watch learn how to use demo sikhe training', false],
            ['Install the app', 'Help', 'pages.install', [], 'install app download mobile phone android iphone desktop windows mac home screen', false],
            ['How to make an invoice', 'Help', 'help', ['#' => 'invoice'], 'create invoice bill first banaye steps learn guide', false],
            ['How to edit, cancel or share an invoice', 'Help', 'help', ['#' => 'finalize'], 'edit cancel delete share whatsapp email print download pdf issue credit note', false],
            ['How to make an e-way bill', 'Help', 'help', ['#' => 'finalize'], 'e-way eway ewaybill bill transport vehicle json goods movement', false],
            ['How to record a payment', 'Help', 'help', ['#' => 'payments'], 'payment received record receipt part payment tds paisa mila jama', false],
            ['How to manage stock', 'Help', 'help', ['#' => 'products'], 'stock inventory item barcode low stock opening quantity', false],
            ['How to add purchases and expenses', 'Help', 'help', ['#' => 'purchases'], 'purchase bill expense itc input credit kharid', false],
            ['How to file GST returns', 'Help', 'help', ['#' => 'gst'], 'gst return file gstr-1 gstr-3b json portal', false],
            ['How to match your bank statement', 'Help', 'help', ['#' => 'bank'], 'bank reconcile statement match entries', false],
            ['How to add your team', 'Help', 'help', ['#' => 'team'], 'team staff accountant role access invite member', false],
            ['Help', 'Help', 'help', [], 'help how to use guide support faq', true],
            ['Take the tour', 'Help', 'dashboard', ['tour' => 1], 'tour guide walkthrough start', false],
        ];

        $out = [];
        foreach ($all as [$label, $group, $route, $params, $keywords, $quick]) {
            // Billing staff land on Invoices, not the dashboard: the tour starts there.
            if ($label === 'Take the tour' && ! Team::can('dashboard')) {
                $route = 'invoices.index';
            }
            if (! Team::can($route)) {
                continue;
            }
            $out[] = [
                'label' => $label,
                'group' => $group,
                'url' => route($route, array_diff_key($params, ['#' => 1])) . (isset($params['#']) ? '#' . $params['#'] : ''),
                'keywords' => $keywords,
                'quick' => $quick,
                // Which picture stands beside it in the results.
                'kind' => ['Create' => 'new', 'Help' => 'help', 'Settings' => 'settings'][$group] ?? 'page',
            ];
        }

        return $out;
    }

    /**
     * The section of the Help guide for the page you are on, for the "Help
     * with this page" button.
     */
    public static function helpAnchor(): string
    {
        $map = [
            'dashboard' => 'dashboard',
            'invoices.show' => 'finalize', 'invoices.*' => 'invoice', 'credit-notes.*' => 'finalize',
            'quotations.*' => 'quotations',
            'purchases.*' => 'purchases', 'finance.expenses*' => 'purchases', 'finance.cash-memos.*' => 'purchases', 'vendors.*' => 'purchases',
            'customers.*' => 'customers', 'imports.*' => 'customers',
            'products.*' => 'products',
            'bank.*' => 'bank',
            'finance.gstr*' => 'gst', 'finance.returns*' => 'gst', 'finance.einvoices*' => 'gst',
            'finance.*' => 'reports', 'reports.*' => 'reports',
            'team.*' => 'team',
            'companies.*' => 'setup', 'company.*' => 'setup', 'settings.*' => 'setup',
        ];
        foreach ($map as $pattern => $anchor) {
            if (request()->routeIs($pattern)) {
                return $anchor;
            }
        }

        return '';
    }
}
