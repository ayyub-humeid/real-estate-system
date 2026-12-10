<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->boolean('is_recommended')->default(false)->after('is_active');
            // A custom plan is agreed with the company directly: it is shown as "Contact us" and never sold online.
            $table->boolean('is_custom')->default(false)->after('is_recommended');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('is_custom');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            // The smallest reminder already sent for the current end date (30, 7, 1, or 0 when it has ended).
            $table->unsignedSmallInteger('reminder_stage')->nullable()->after('canceled_at');
        });

        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('months')->nullable()->after('amount');
            $table->text('notes')->nullable()->after('transaction_reference');
            $table->foreignId('recorded_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn(['months', 'notes']);
        });
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('reminder_stage'));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['is_recommended', 'is_custom', 'sort_order']));
    }
};
