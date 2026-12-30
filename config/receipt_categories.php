<?php

/**
 * Money received that is not from a sale.
 *
 *  income    adds to the profit. The rest (capital, loans, refunds) does not.
 *  internal  the business's own money moving between its accounts: left out
 *            of cash received too.
 */
return [
    'interest'     => ['label' => 'Interest received', 'income' => true],
    'incentive'    => ['label' => 'Cashback, discount or incentive', 'income' => true],
    'dividend'     => ['label' => 'Dividend or investment income', 'income' => true],
    'insurance'    => ['label' => 'Insurance claim', 'income' => true],
    'other_income' => ['label' => 'Other income', 'income' => true],

    'capital'      => ['label' => 'Money put in by the owner or a partner', 'income' => false],
    'loan'         => ['label' => 'Loan received', 'income' => false],
    'loan_back'    => ['label' => 'Loan or staff advance returned to you', 'income' => false],
    'deposit_back' => ['label' => 'Security deposit returned to you', 'income' => false],
    'refund'       => ['label' => 'Refund from a supplier', 'income' => false],
    'tax_refund'   => ['label' => 'GST or income tax refund', 'income' => false],
    'own_transfer' => ['label' => 'Transfer from your own account', 'income' => false, 'internal' => true],
    'cash_deposit' => ['label' => 'Cash deposited in the bank', 'income' => false, 'internal' => true],
];
