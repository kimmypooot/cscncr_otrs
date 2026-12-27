<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. The person who asks is known by the email address of their account, as everywhere else. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_requests', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('requester_name');
            $table->string('agency');
            $table->string('title');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('venue');
            $table->unsignedInteger('people')->nullable();
            $table->string('status', 16)->index();
            // Typed in: HRD shares one account.
            $table->string('handled_by', 160)->nullable();
            $table->text('requirements')->nullable();
            // Beside the proposed ones, so both can be read later.
            $table->date('confirmed_start')->nullable();
            $table->date('confirmed_end')->nullable();
            $table->string('confirmed_venue')->nullable();
            $table->decimal('payment_amount', 10, 2)->nullable();
            // Why it was declined or cancelled.
            $table->text('reason')->nullable();
            $table->timestamp('ord_told_at')->nullable();
            $table->timestamp('training_added_at')->nullable();
            $table->timestamp('documents_complete_at')->nullable();
            $table->timestamps();
        });

        Schema::create('agency_request_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agency_request_id')->index();
            $table->string('kind', 16);
            $table->string('file_path', 500);
            $table->string('original_name');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_request_files');
        Schema::dropIfExists('agency_requests');
    }
};
