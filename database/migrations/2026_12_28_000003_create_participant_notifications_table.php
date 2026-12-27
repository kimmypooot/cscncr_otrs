<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New table only. There is no foreign key to `participants`, which belongs to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participant_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id')->index();
            $table->string('title', 120);
            // As it was then: a transfer changes the one on the registration.
            $table->string('training');
            $table->text('text');
            // The page of the account it opens.
            $table->string('page', 20);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participant_notifications');
    }
};
