<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('station_payment_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('station_id')->nullable()->index();
            $table->string('node_name')->index();
            $table->string('source_type', 20); // csv, pdf, image

            // Reverse -> Large / Medium / Small
            $table->decimal('reverse_large', 12, 2)->default(0);
            $table->decimal('reverse_medium', 12, 2)->default(0);
            $table->decimal('reverse_small', 12, 2)->default(0);

            // Postpayment Forward -> Large / Medium / Small
            $table->decimal('postpayment_forward_large', 12, 2)->default(0);
            $table->decimal('postpayment_forward_medium', 12, 2)->default(0);
            $table->decimal('postpayment_forward_small', 12, 2)->default(0);

            // Prepayment Forward -> Large / Medium / Small
            $table->decimal('prepayment_forward_large', 12, 2)->default(0);
            $table->decimal('prepayment_forward_medium', 12, 2)->default(0);
            $table->decimal('prepayment_forward_small', 12, 2)->default(0);

            // Grand Total
            $table->decimal('grand_total', 14, 2)->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('station_payment_breakdowns');
    }
};