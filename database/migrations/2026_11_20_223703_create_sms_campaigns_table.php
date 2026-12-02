<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sms_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('title')->default('Pickup Batch');
            $table->text('default_message');
            $table->unsignedInteger('batch_size')->default(25);
            $table->string('status')->default('draft'); // draft, queued, processing, completed
            $table->string('laravel_batch_id')->nullable();
            $table->unsignedInteger('total_extracted')->default(0);
            $table->unsignedInteger('total_eligible')->default(0);
            $table->unsignedInteger('total_excluded')->default(0);
            $table->unsignedInteger('total_sent')->default(0);
            $table->unsignedInteger('total_failed')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_campaigns');
    }
};