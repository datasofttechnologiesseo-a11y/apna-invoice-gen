<?php

/**
 * What a bank line usually is, from the words in its narration. The first
 * rule that fits is used. Checked by the user before anything is recorded.
 *
 *  as    a key of config/expense_categories.php (out) or
 *        config/receipt_categories.php (in), or "ignore"
 *  sure  ticked on the list. The rest are shown for the user to decide.
 *  note  shown under the line.
 */
return [
    'out' => [
        ['words' => '/\bEMI\b|\bLOAN\b/', 'as' => null, 'note' => 'Loan repayment? Only the interest is an expense. Enter that part from Expenses.'],
        ['words' => '/\bGST\s*(PAYMENT|PMT|CHALLAN)|\bGSTN\b|\bGOODS AND SERVICES TAX\b/', 'as' => 'ignore', 'note' => 'GST paid to the government is not a cost, so it is not added to expenses.'],
        ['words' => '/\b(CBDT|TDS|TIN\s*2|INCOME\s*TAX|ITNS|DIRECT\s*TAX)\b/', 'as' => 'ignore', 'note' => 'Income tax and TDS paid to the government are not a business cost.'],
        ['words' => '/\b(ATM|ATW|NWD|CASH\s*(WDL|WITHDRAWAL|WDR)|CSH\s*WDL)\b/', 'as' => 'ignore', 'sure' => true, 'note' => 'Cash withdrawn. Enter what it was spent on as cash expenses.'],
        ['words' => '/\b(SELF|OWN\s*(A\/?C|ACCOUNT)|SWEEP|FD\s*BOOK(ED|ING)?)\b/', 'as' => 'ignore', 'sure' => true, 'note' => 'Your own money moved to another account.'],
        ['words' => '/\b(SALARY|SALARIES|WAGES)\b/', 'as' => 'salaries', 'sure' => true],
        ['words' => '/\bRENT\b/', 'as' => 'rent', 'sure' => true],
        ['words' => '/\b(ELECTRICITY|ELECTRIC\s*BILL|MSEDCL|MAHADISCOM|BESCOM|BSES|UPPCL|TNEB|TANGEDCO|TATA\s*POWER|TORRENT\s*POWER|ADANI\s*ELEC\w*|WATER\s*BILL|AIRTEL|JIO|VODAFONE|BSNL|BROADBAND)\b/', 'as' => 'utilities', 'sure' => true],
        ['words' => '/\b(PETROL|DIESEL|FUEL|CNG|PETROLEUM|FILLING\s*STATION|HPCL|BPCL|IOCL|INDIAN\s*OIL)\b/', 'as' => 'fuel', 'sure' => true],
        ['words' => '/\b(IRCTC|UBER|OLA|RAPIDO|MAKEMYTRIP|REDBUS|FASTAG)\b/', 'as' => 'travel', 'sure' => true],
        ['words' => '/\b(COURIER|DTDC|BLUE\s*DART|DELHIVERY|INDIA\s*POST|SPEED\s*POST)\b/', 'as' => 'courier', 'sure' => true],
        ['words' => '/\b(FACEBOOK|META\s*ADS|GOOGLE\s*ADS|ADVERTISING|ADVERTISEMENT)\b/', 'as' => 'marketing', 'sure' => true],
        ['words' => '/\b(GODADDY|HOSTINGER|MICROSOFT|GOOGLE\s*(WORKSPACE|CLOUD)|AMAZON\s*WEB\s*SERVICES)\b/', 'as' => 'software', 'sure' => true],
        ['words' => '/\b(STATIONERY|PRINTING)\b/', 'as' => 'office_supplies', 'sure' => true],
        ['words' => '/\b(REPAIRS?|MAINTENANCE)\b/', 'as' => 'repairs'],
        ['words' => '/\b(INSURANCE|PREMIUM)\b/', 'as' => 'insurance', 'note' => 'Only a policy of the business is an expense, not your own.'],
        ['words' => '/\b(SWIGGY|ZOMATO)\b/', 'as' => 'food'],
        // Last, so "COURIER CHARGES" is not a bank charge. Not ticked when the
        // line names somebody: "UPI RAMESH LABOUR CHARGES".
        ['words' => '/\b(CHRGS?|CHGS?|CHARGES?|MIN\s*BAL\w*|(ANNUAL|LOCKER|SMS|CARD|IMPS|NEFT|RTGS)\s*FEES?)\b/', 'as' => 'bank_charges', 'sure' => true, 'unnamed' => true],
        ['words' => '/\b(INT\W*(COLL\w*|DR|DEBIT)|INTEREST)\b/', 'as' => 'bank_charges', 'sure' => true, 'unnamed' => true],
    ],

    'in' => [
        ['words' => '/\b(GST|INCOME\s*TAX|ITDTAX|IT|TAX|CBDT)\W*REFUND|\bITDTAX\b/', 'as' => 'tax_refund', 'sure' => true],
        ['words' => '/\b(REFUND|REVERSAL|REVERSED|RETURNED)\b/', 'as' => 'refund', 'note' => 'Refund from a supplier? A payment that failed and came back can be left out with the line that sent it.'],
        ['words' => '/\b(INT\W*(PD|PAID|CR|CREDIT)|INTEREST|SBINT)\b/', 'as' => 'interest', 'sure' => true, 'unnamed' => true],
        ['words' => '/\b(CASHBACK|INCENTIVE|REWARDS?)\b/', 'as' => 'incentive', 'sure' => true],
        ['words' => '/\b(DIVIDEND|DIV)\b/', 'as' => 'dividend', 'sure' => true],
        ['words' => '/\b(LOAN|DISBURSE?MENT|DISBURSAL)\b/', 'as' => 'loan'],
        ['words' => '/\b(CASH\s*DEP\w*|CDM|BY\s*CASH)\b/', 'as' => 'cash_deposit', 'note' => 'Cash from sales? Its invoices or cash receipts are entered separately.'],
        ['words' => '/\b(SELF|OWN\s*(A\/?C|ACCOUNT)|SWEEP|FD\s*(CLOS\w*|MATUR\w*))\b/', 'as' => 'own_transfer', 'sure' => true],
    ],
];
