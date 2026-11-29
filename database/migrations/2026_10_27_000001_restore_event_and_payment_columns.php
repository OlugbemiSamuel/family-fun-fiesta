<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The live database has carried extra columns (event flags, capacities, payment
 * status/currency breakdowns, check-in data) that were never captured in a
 * migration. See AGENTS.md "Schema drift warning".
 *
 * This migration adds them back additively, so the migrated schema matches the
 * shape the application expects without touching or dropping existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Categories — event/tier metadata used by the ticket page.
        $this->add('categories', 'description', fn (Blueprint $table) => $table->text('description')->nullable());
        $this->add('categories', 'admits', fn (Blueprint $table) => $table->unsignedInteger('admits')->default(1));
        $this->add('categories', 'capacity', fn (Blueprint $table) => $table->unsignedInteger('capacity')->nullable());
        $this->add('categories', 'is_active', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        $this->add('categories', 'event', fn (Blueprint $table) => $table->string('event')->default('ff'));
        $this->add('categories', 'slug', fn (Blueprint $table) => $table->string('slug')->nullable());
        $this->add('categories', 'sort_order', fn (Blueprint $table) => $table->integer('sort_order')->default(0));

        // Bookers — distinguishes buyers from invited guests in the dashboard.
        $this->add('bookers', 'is_buyer', fn (Blueprint $table) => $table->boolean('is_buyer')->default(false));

        // Bookings — payment link, admitted headcount and gate check-in state.
        $this->add('bookings', 'payment_id', fn (Blueprint $table) => $table->unsignedBigInteger('payment_id')->nullable());
        $this->add('bookings', 'quantity', fn (Blueprint $table) => $table->unsignedInteger('quantity')->default(1));
        $this->add('bookings', 'status', fn (Blueprint $table) => $table->string('status')->default('valid'));
        $this->add('bookings', 'checked_in_at', fn (Blueprint $table) => $table->timestamp('checked_in_at')->nullable());
        $this->add('bookings', 'checked_in_by', fn (Blueprint $table) => $table->unsignedBigInteger('checked_in_by')->nullable());
        $this->add('bookings', 'qr_path', fn (Blueprint $table) => $table->string('qr_path')->nullable());

        // Payments — normalized status plus kobo-accurate amounts for reporting.
        $this->add('payments', 'status', fn (Blueprint $table) => $table->string('status')->default('pending'));
        $this->add('payments', 'currency', fn (Blueprint $table) => $table->string('currency', 8)->default('NGN'));
        $this->add('payments', 'amount_minor', fn (Blueprint $table) => $table->unsignedBigInteger('amount_minor')->nullable());
        $this->add('payments', 'expected_amount_minor', fn (Blueprint $table) => $table->unsignedBigInteger('expected_amount_minor')->nullable());
        $this->add('payments', 'paid_at', fn (Blueprint $table) => $table->timestamp('paid_at')->nullable());
        $this->add('payments', 'channel', fn (Blueprint $table) => $table->string('channel')->nullable());
        $this->add('payments', 'metadata', fn (Blueprint $table) => $table->text('metadata')->nullable());
        $this->add('payments', 'notified_at', fn (Blueprint $table) => $table->timestamp('notified_at')->nullable());
    }

    public function down(): void
    {
        // Intentionally empty: these columns hold live event, booking and payment
        // data. Removing them on rollback would destroy production records.
    }

    private function add(string $table, string $column, callable $definition): void
    {
        if (Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, $definition);
    }
};
