<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * More kinds of sales document, each on an existing table:
 *  - invoices.document_type: 'invoice' (every existing row) or 'debit_note'
 *    (Section 34(3)), with original_invoice_id pointing to the invoice it
 *    adds to;
 *  - quotations.doc_type: 'quotation' (every existing row), 'proforma' or
 *    'challan' (Rule 55), with the challan's purpose.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'document_type')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->string('document_type', 12)->default('invoice');
                $table->unsignedBigInteger('original_invoice_id')->nullable()->index();
            });
        }
        if (! Schema::hasColumn('quotations', 'doc_type')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->string('doc_type', 12)->default('quotation');
                $table->string('challan_purpose', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'document_type')) {
            Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['document_type', 'original_invoice_id']));
        }
        if (Schema::hasColumn('quotations', 'doc_type')) {
            Schema::table('quotations', fn (Blueprint $table) => $table->dropColumn(['doc_type', 'challan_purpose']));
        }
    }
};
