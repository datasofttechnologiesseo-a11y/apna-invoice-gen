<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax category (taxable / nil rated / exempt / non-GST) and compensation
 * cess on items and invoice lines, how a purchase line's credit is used
 * (Rule 42), and the Rule 42 reversals a business has accepted.
 *
 * Additive only, with defaults that read every existing row as before:
 *  - tax_category 'taxable': a taxable line at 0% is reported as nil rated
 *    (App\Support\TaxCategory::effective), which is what every 0% line was.
 *  - cess 0: no existing figure, PDF or return changes.
 *  - itc_use 'common': all credit is common credit until marked otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'tax_category')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('tax_category', 10)->default('taxable')->after('gst_rate');
                $table->decimal('cess_rate', 7, 3)->default(0)->after('tax_category');
            });
        }

        if (! Schema::hasColumn('invoice_items', 'tax_category')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->string('tax_category', 10)->default('taxable')->after('gst_rate');
                $table->decimal('cess_rate', 7, 3)->default(0)->after('igst_amount');
                $table->decimal('cess_amount', 14, 2)->default(0)->after('cess_rate');
            });
        }

        if (! Schema::hasColumn('invoices', 'total_cess')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->decimal('total_cess', 14, 2)->default(0)->after('total_igst');
            });
        }

        if (! Schema::hasColumn('purchase_bill_items', 'itc_use')) {
            Schema::table('purchase_bill_items', function (Blueprint $table) {
                $table->string('itc_use', 10)->default('common')->after('igst_amount');
            });
        }

        if (! Schema::hasTable('gst_itc_reversals')) {
            Schema::create('gst_itc_reversals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('rule', 20)->default('rule42');
                $table->date('period_start');
                $table->date('period_end');
                $table->decimal('igst', 14, 2)->default(0);
                $table->decimal('cgst', 14, 2)->default(0);
                $table->decimal('sgst', 14, 2)->default(0);
                // The working as it stood when accepted (turnover, common credit).
                $table->json('working')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'rule', 'period_start', 'period_end'], 'gst_itc_reversals_period_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gst_itc_reversals');
        foreach ([
            'purchase_bill_items' => ['itc_use'],
            'invoices' => ['total_cess'],
            'invoice_items' => ['tax_category', 'cess_rate', 'cess_amount'],
            'products' => ['tax_category', 'cess_rate'],
        ] as $table => $columns) {
            if (Schema::hasColumn($table, $columns[0])) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
            }
        }
    }
};
