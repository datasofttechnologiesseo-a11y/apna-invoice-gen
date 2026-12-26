<?php

// E-way bills, e-invoices, advances, recurring invoices and bank matching, loaded inside the auth:sanctum + team group in routes/api.php.
//
// Every route is named "api.<web route name>", so App\Http\Middleware\ActAsTeamMember
// applies the website's team-role rules (CompanyMember::RULES) to the app.

use App\Http\Controllers\Api\AdvanceController;
use App\Http\Controllers\Api\BankController;
use App\Http\Controllers\Api\EInvoiceController;
use App\Http\Controllers\Api\EwayBillController;
use App\Http\Controllers\Api\RecurringInvoiceController;
use Illuminate\Support\Facades\Route;

// E-way bill of one invoice: details, transport, the portal's file, the number it gave
Route::get('invoices/{invoice}/eway-bill', [EwayBillController::class, 'detail'])->name('api.invoices.eway-bill');
Route::post('invoices/{invoice}/eway-bill/transport', [EwayBillController::class, 'transport'])->name('api.invoices.eway-bill.transport');
Route::get('invoices/{invoice}/eway-bill/json', [EwayBillController::class, 'download'])->name('api.invoices.eway-bill.json');
Route::post('invoices/{invoice}/eway-bill', [EwayBillController::class, 'number'])->name('api.invoices.eway-bill.store');

// E-invoice of one invoice, and the month's file and results
Route::get('invoices/{invoice}/e-invoice', [EInvoiceController::class, 'detail'])->name('api.invoices.einvoice');
Route::get('invoices/{invoice}/e-invoice/json', [EInvoiceController::class, 'download'])->name('api.invoices.einvoice.json');
Route::post('invoices/{invoice}/e-invoice', [EInvoiceController::class, 'irn'])->middleware('throttle:30,1,api-irn')->name('api.invoices.einvoice.store');
Route::delete('invoices/{invoice}/e-invoice', [EInvoiceController::class, 'removeIrn'])->name('api.invoices.einvoice.destroy');
Route::get('finance/e-invoices', [EInvoiceController::class, 'monthly'])->name('api.finance.einvoices');
Route::get('finance/e-invoices/json', [EInvoiceController::class, 'monthlyFile'])->name('api.finance.einvoices.json');
Route::post('finance/e-invoices/import', [EInvoiceController::class, 'results'])->middleware('throttle:20,1,api-irn-bulk')->name('api.finance.einvoices.import');

// Advances received before the invoice, their vouchers and refunds
Route::get('advances', [AdvanceController::class, 'list'])->name('api.advances.index');
Route::post('advances', [AdvanceController::class, 'record'])->name('api.advances.store');
Route::get('advances/{advance}', [AdvanceController::class, 'detail'])->name('api.advances.show');
Route::get('advances/{advance}/pdf', [AdvanceController::class, 'pdf'])->name('api.advances.pdf');
Route::delete('advances/{advance}', [AdvanceController::class, 'delete'])->name('api.advances.destroy');
Route::post('advances/{advance}/refunds', [AdvanceController::class, 'payBack'])->name('api.advances.refunds.store');
Route::get('advances/{advance}/refunds/{refund}/pdf', [AdvanceController::class, 'refundPdf'])->name('api.advances.refunds.pdf');
Route::delete('advances/{advance}/refunds/{refund}', [AdvanceController::class, 'undoRefund'])->name('api.advances.refunds.destroy');
Route::get('invoices/{invoice}/advances', [AdvanceController::class, 'openForInvoice'])->name('api.invoices.advances.index');
Route::post('invoices/{invoice}/adjust-advance', [AdvanceController::class, 'setAgainst'])->name('api.invoices.advances.adjust');

// Recurring invoices
Route::get('recurring-invoices', [RecurringInvoiceController::class, 'all'])->name('api.recurring-invoices.index');
Route::post('invoices/{invoice}/recurring', [RecurringInvoiceController::class, 'repeat'])->name('api.invoices.recurring.store');
Route::post('recurring-invoices/{recurring}/toggle', [RecurringInvoiceController::class, 'switch'])->name('api.recurring-invoices.toggle');
Route::delete('recurring-invoices/{recurring}', [RecurringInvoiceController::class, 'stop'])->name('api.recurring-invoices.destroy');

// Bank statement matching
Route::get('bank', [BankController::class, 'lines'])->name('api.bank.index');
Route::post('bank', [BankController::class, 'read'])->middleware('throttle:20,1,api-bank')->name('api.bank.upload');
Route::post('bank/auto-match', [BankController::class, 'pairAll'])->name('api.bank.auto-match');
Route::post('bank/settle', [BankController::class, 'settle'])->name('api.bank.settle-sure');
Route::post('bank/lines/{line}/match', [BankController::class, 'pair'])->name('api.bank.lines.match');
Route::post('bank/lines/{line}/unmatch', [BankController::class, 'unpair'])->name('api.bank.lines.unmatch');
Route::post('bank/lines/{line}/ignore', [BankController::class, 'skip'])->name('api.bank.lines.ignore');
Route::delete('bank/statements/{statement}', [BankController::class, 'removeStatement'])->name('api.bank.statements.destroy');
