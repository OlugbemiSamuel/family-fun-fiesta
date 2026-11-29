<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('tx_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep this column nullable to preserve pending payment records.
    }
};
