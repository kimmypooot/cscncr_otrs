<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. There is no foreign key to `participants`, which belongs to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailed_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id')->index();
            $table->string('address', 500);
            $table->string('mobile', 20);
            // The fee on the day of the request; the setting may change later.
            $table->decimal('courier_fee', 8, 2);
            $table->string('proof_file', 500);
            $table->string('status', 16)->index();
            $table->string('courier', 100)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('mailed_receipt_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mailed_receipt_id')->index();
            $table->string('status', 16);
            $table->text('remark')->nullable();
            // Null when the participant did it.
            $table->string('made_by', 128)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailed_receipt_steps');
        Schema::dropIfExists('mailed_receipts');
    }
};
