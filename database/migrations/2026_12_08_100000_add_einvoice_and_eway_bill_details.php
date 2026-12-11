<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-invoice (Rule 48(4)) and e-way bill (Rule 138) details, prepared as JSON
 * for the free government portals' bulk upload and recorded back on the
 * invoice. Additive only: every column is nullable or defaults off, so no
 * existing invoice, PDF or company setting changes.
 *
 *  - invoices.irn / irn_ack_number / irn_ack_date / irn_signed_qr: what the
 *    IRP returns; the signed QR is printed as the e-invoice QR code
 *  - invoices.eway_bill_date / eway_bill_valid_until: beside the existing
 *    eway_bill_number
 *  - invoices.transport_distance_km / transport_doc_number / transport_doc_date:
 *    Part B details the e-way bill needs (rail, air and ship need the document)
 *  - companies.einvoice_enabled: the business is under e-invoicing (aggregate
 *    turnover above Rs 5 crore); shows the e-invoice steps on invoices
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('irn', 64)->nullable()->index()->after('eway_bill_number');
            $table->string('irn_ack_number', 20)->nullable()->after('irn');
            $table->dateTime('irn_ack_date')->nullable()->after('irn_ack_number');
            $table->text('irn_signed_qr')->nullable()->after('irn_ack_date');
            $table->dateTime('eway_bill_date')->nullable()->after('irn_signed_qr');
            $table->dateTime('eway_bill_valid_until')->nullable()->after('eway_bill_date');
            $table->unsignedSmallInteger('transport_distance_km')->nullable()->after('eway_bill_valid_until');
            $table->string('transport_doc_number', 15)->nullable()->after('transport_distance_km');
            $table->date('transport_doc_date')->nullable()->after('transport_doc_number');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('einvoice_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['irn']);
            $table->dropColumn([
                'irn', 'irn_ack_number', 'irn_ack_date', 'irn_signed_qr',
                'eway_bill_date', 'eway_bill_valid_until',
                'transport_distance_km', 'transport_doc_number', 'transport_doc_date',
            ]);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('einvoice_enabled');
        });
    }
};
