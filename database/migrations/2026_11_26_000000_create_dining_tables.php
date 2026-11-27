<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedInteger('ticket_value_cents')->default(700);
            $table->unsignedInteger('breakfast_price_cents')->default(700);
            $table->unsignedInteger('lunch_price_cents')->default(700);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::table('dining_settings')->insert(['id' => 1]);

        Schema::create('pensioners', function (Blueprint $table): void {
            $table->increments('id');
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('dni', 8)->nullable()->unique();
            $table->string('full_name')->index();
            $table->string('search_name')->index();
            $table->string('phone', 15)->nullable()->index();
            $table->boolean('active')->default(true);
            $table->boolean('fingerprint_enrolled')->default(false);
            $table->boolean('temporary_profile')->default(false);
            $table->bigInteger('balance_cents')->default(0);
            $table->unsignedBigInteger('tickets_balance')->default(0);
            $table->timestamps();
            $table->index(['active', 'full_name']);
            $table->index(['fingerprint_enrolled', 'full_name']);
        });

        Schema::create('cash_sessions', function (Blueprint $table): void {
            $table->id();
            // Zero identifies the open shift. A closed shift uses its own ID.
            $table->unsignedBigInteger('open_slot')->unique();
            $table->enum('status', ['open', 'closed']);
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('opened_by_name');
            $table->timestamp('opened_at');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closed_by_name')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('opening_cash_cents');
            $table->unsignedBigInteger('cash_inflow_cents')->default(0);
            $table->unsignedBigInteger('expected_cash_cents');
            $table->unsignedBigInteger('expected_tickets')->default(0);
            $table->unsignedBigInteger('expected_ticket_amount_cents')->default(0);
            $table->index(['status', 'closed_at']);
        });

        Schema::create('cash_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_session_id')->constrained();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operator_name');
            $table->timestamp('audited_at');
            $table->boolean('is_final');
            $table->unsignedBigInteger('expected_tickets');
            $table->unsignedBigInteger('counted_tickets');
            $table->unsignedBigInteger('expected_ticket_amount_cents');
            $table->unsignedBigInteger('counted_ticket_amount_cents');
            $table->unsignedInteger('ticket_unit_cents');
            $table->unsignedBigInteger('expected_cash_cents');
            $table->unsignedBigInteger('counted_cash_cents');
            $table->bigInteger('ticket_diff');
            $table->bigInteger('ticket_amount_diff_cents');
            $table->bigInteger('cash_diff_cents');
            $table->index(['cash_session_id', 'id']);
        });

        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->uuid('idempotency_key')->unique();
            $table->char('request_hash', 64);
            $table->unsignedInteger('pensioner_id');
            $table->foreign('pensioner_id')->references('id')->on('pensioners');
            $table->string('pensioner_name');
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operator_name');
            $table->foreignId('cash_session_id')->nullable()->constrained();
            $table->enum('source', ['global_search', 'manual_search', 'biometric_match']);
            $table->string('picked_up_by')->nullable();
            $table->unsignedInteger('breakfasts');
            $table->unsignedInteger('lunches');
            $table->unsignedBigInteger('consumption_cents');
            $table->unsignedInteger('tickets_count');
            $table->unsignedInteger('ticket_unit_cents');
            $table->unsignedBigInteger('ticket_amount_cents');
            $table->bigInteger('balance_before_cents');
            $table->bigInteger('balance_after_cents');
            $table->date('service_date');
            $table->timestamp('recorded_at');
            $table->index(['service_date', 'id']);
            $table->index(['pensioner_id', 'service_date', 'id']);
        });

        Schema::create('attendance_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            $table->enum('meal', ['breakfast', 'lunch']);
            $table->enum('menu_type', ['economic', 'special']);
            $table->unsignedInteger('portions');
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedBigInteger('subtotal_cents');
            $table->index('attendance_id');
        });

        Schema::create('cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('cash_session_id')->constrained();
            $table->foreignId('attendance_id')->nullable()->constrained();
            $table->unsignedInteger('pensioner_id')->nullable();
            $table->foreign('pensioner_id')->references('id')->on('pensioners');
            $table->string('pensioner_name')->nullable();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operator_name');
            $table->enum('type', ['opening', 'closing', 'ticket_credit', 'cash_payment']);
            $table->string('description', 300);
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedInteger('ticket_count')->nullable();
            $table->unsignedInteger('ticket_unit_cents')->nullable();
            $table->unsignedBigInteger('consumption_cents')->nullable();
            $table->bigInteger('resulting_balance_cents')->nullable();
            $table->date('service_date');
            $table->timestamp('recorded_at');
            $table->unique(['attendance_id', 'type']);
            $table->index(['service_date', 'id']);
            $table->index(['type', 'service_date', 'id']);
            $table->index(['cash_session_id', 'id']);
            $table->index(['pensioner_id', 'service_date', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('attendance_items');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('cash_audits');
        Schema::dropIfExists('cash_sessions');
        Schema::dropIfExists('pensioners');
        Schema::dropIfExists('dining_settings');
    }
};
