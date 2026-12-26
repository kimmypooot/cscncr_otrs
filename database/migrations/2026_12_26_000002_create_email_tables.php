<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. There is no foreign key to `participants`, which belongs to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            // Set only on the built-in emails, which have a row once HRD has edited them.
            $table->string('code', 32)->nullable()->unique();
            $table->string('name', 100);
            $table->string('subject', 200);
            $table->text('body');
            $table->string('updated_by', 128);
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id')->nullable()->index();
            $table->string('recipient_name', 254)->nullable();
            $table->string('recipient_email', 254);
            $table->string('subject', 254);
            $table->boolean('sent');
            // Null when OTRS sent it by itself.
            $table->string('sent_by', 128)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
    }
};
