<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
  public function up(): void
{
    Schema::create('email_campaign_logs', function (Blueprint $table) {
        $table->id();
        $table->string('email')->index();
        $table->string('name')->nullable();
        $table->string('tracking_token')->unique();
        $table->string('batch_week')->default('week_1'); // e.g., week_1, week_2
        $table->string('status')->default('queued'); // queued, sent, failed, opened
        $table->text('error_message')->nullable();
        $table->timestamp('sent_at')->nullable();
        $table->timestamp('opened_at')->nullable();
        $table->timestamps();
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_campaign_logs');
    }
};

