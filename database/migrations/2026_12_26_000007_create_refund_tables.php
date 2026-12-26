<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. There is no foreign key to `participants`, which belongs to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id')->index();
            $table->decimal('amount', 10, 2);
            $table->text('reason');
            $table->string('account_name', 160);
            $table->string('bank_name', 160);
            // Encrypted, so longer than the number itself.
            $table->text('account_number');
            $table->string('status', 16)->index();
            $table->timestamps();
        });

        Schema::create('refund_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('refund_request_id')->index();
            $table->string('status', 16);
            $table->text('remark')->nullable();
            // Null when the participant asked.
            $table->string('made_by', 128)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_steps');
        Schema::dropIfExists('refund_requests');
    }
};
