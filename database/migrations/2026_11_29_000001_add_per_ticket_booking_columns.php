<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-ticket booking rows: one row per individual ticket/QR instead of one
 * row with quantity=N. Additive only — existing bookings keep working.
 *
 * Columns:
 *  - order_id: shared order code across all ticket units in one purchase
 *  - ticket_number: which ticket unit within the order (1, 2, 3...)
 *  - group_label: "Group 1", "Group 2"... or "Standard"
 *  - attendee_name / attendee_email: per-ticket attendee details (toggle ON)
 *  - notified_at: per-ticket send timestamp for manual resend tracking
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->add('bookings', 'order_id', fn (Blueprint $table) => $table->string('order_id')->nullable()->after('code'));
        $this->add('bookings', 'ticket_number', fn (Blueprint $table) => $table->unsignedSmallInteger('ticket_number')->nullable()->after('order_id'));
        $this->add('bookings', 'group_label', fn (Blueprint $table) => $table->string('group_label')->nullable()->after('ticket_number'));
        $this->add('bookings', 'attendee_name', fn (Blueprint $table) => $table->string('attendee_name')->nullable()->after('group_label'));
        $this->add('bookings', 'attendee_email', fn (Blueprint $table) => $table->string('attendee_email')->nullable()->after('attendee_name'));
        $this->add('bookings', 'notified_at', fn (Blueprint $table) => $table->timestamp('notified_at')->nullable()->after('attendee_email'));
    }

    public function down(): void
    {
        // Intentionally empty: these columns hold live booking data.
    }

    private function add(string $table, string $column, callable $definition): void
    {
        if (Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, $definition);
    }
};
