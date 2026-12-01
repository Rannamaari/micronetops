<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discounts as an MVR amount or a percentage, with a reason.
 * jobs.discount (existing) keeps holding the final MVR amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_sales_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('daily_sales_logs', 'discount_type')) {
                $table->string('discount_type', 10)->nullable();
            }
            if (!Schema::hasColumn('daily_sales_logs', 'discount_value')) {
                $table->decimal('discount_value', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('daily_sales_logs', 'discount_reason')) {
                $table->string('discount_reason')->nullable();
            }
        });

        Schema::table('jobs', function (Blueprint $table) {
            if (!Schema::hasColumn('jobs', 'discount_type')) {
                $table->string('discount_type', 10)->nullable();
            }
            if (!Schema::hasColumn('jobs', 'discount_value')) {
                $table->decimal('discount_value', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('jobs', 'discount_reason')) {
                $table->string('discount_reason')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('daily_sales_logs', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value', 'discount_reason']);
        });
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value', 'discount_reason']);
        });
    }
};
