<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voucher potongan (persen / nominal) & pajak (PPN) saat pembelian paket.
 *
 * - vouchers: dikelola dari Backoffice > Voucher.
 * - payment_transactions: rincian voucher & pajak per transaksi
 *   (gross_amount tetap = total yang dibayar ke DOKU).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vouchers')) {
            Schema::create('vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 120);
                $table->string('description', 255)->nullable();
                $table->string('type', 10)->default('percent'); // percent | fixed
                $table->decimal('value', 15, 2);
                $table->decimal('max_discount', 15, 2)->nullable(); // batas potongan untuk persen
                $table->decimal('min_purchase', 15, 2)->nullable();
                $table->json('applies_to')->nullable();  // jenis pembelian; null = semua
                $table->json('plan_ids')->nullable();    // paket; null = semua
                $table->string('billing_cycle', 10)->nullable(); // monthly | yearly | null = semua
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->unsignedInteger('usage_limit')->nullable();       // total pemakaian
                $table->unsignedInteger('per_company_limit')->nullable(); // per perusahaan
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('payment_transactions', function (Blueprint $table) {
            if (!Schema::hasColumn('payment_transactions', 'voucher_id')) {
                $table->unsignedBigInteger('voucher_id')->nullable()->after('discount_amount')->index();
                $table->string('voucher_code', 40)->nullable()->after('voucher_id');
                $table->decimal('voucher_discount', 15, 2)->default(0)->after('voucher_code');
                $table->decimal('subtotal_amount', 15, 2)->nullable()->after('voucher_discount');
                $table->string('tax_name', 30)->nullable()->after('subtotal_amount');
                $table->decimal('tax_rate', 5, 2)->default(0)->after('tax_name');
                $table->decimal('tax_amount', 15, 2)->default(0)->after('tax_rate');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            if (Schema::hasColumn('payment_transactions', 'voucher_id')) {
                $table->dropIndex(['voucher_id']);
                $table->dropColumn(['voucher_id', 'voucher_code', 'voucher_discount', 'subtotal_amount', 'tax_name', 'tax_rate', 'tax_amount']);
            }
        });

        Schema::dropIfExists('vouchers');
    }
};
