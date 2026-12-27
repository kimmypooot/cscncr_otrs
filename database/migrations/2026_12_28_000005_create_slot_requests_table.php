<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One person and one training: waiting for a slot, or having one held for them.
        Schema::create('slot_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('training_id');
            $table->string('email', 191);
            $table->string('name', 255);
            $table->string('status', 16);
            // Whoever joined first is offered first.
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['training_id', 'email']);
            $table->index(['status', 'expires_at']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slot_requests');
    }
};
