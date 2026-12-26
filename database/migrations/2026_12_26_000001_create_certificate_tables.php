<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. There is no foreign key to `participants`, which belongs to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_batches', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('training_name', 254);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('mode', 16);
            $table->string('venue', 254);
            $table->unsignedSmallInteger('hours')->nullable();
            $table->string('hour_type', 64)->nullable();
            $table->string('issued_by', 128);
            $table->timestamps();
        });

        Schema::create('issued_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->unsignedBigInteger('participant_id')->nullable();
            $table->foreignId('certificate_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('recipient_name', 254);
            $table->string('recipient_position', 254)->nullable();
            $table->string('recipient_agency', 254)->nullable();
            // Null on an Appearance, which has no number.
            $table->string('number', 32)->nullable()->unique();
            $table->string('token', 64)->unique();
            $table->string('training_name', 254);
            $table->string('date_text', 128);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('mode', 16);
            $table->string('venue', 254);
            $table->unsignedSmallInteger('hours')->nullable();
            $table->string('hour_type', 64)->nullable();
            $table->string('file_path', 254)->nullable();
            // What participants.cert_file named before this one, if issued before the formats existed.
            $table->string('earlier_file', 254)->nullable();
            $table->string('issued_by', 128);
            $table->dateTime('issued_at');
            $table->dateTime('regenerated_at')->nullable();
            $table->dateTime('emailed_at')->nullable();
            $table->timestamps();
            $table->unique(['participant_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_certificates');
        Schema::dropIfExists('certificate_batches');
    }
};
