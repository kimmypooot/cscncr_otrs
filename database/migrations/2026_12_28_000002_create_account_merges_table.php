<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New table only, for the temporary Duplicate Accounts page: what was merged, and how to take it back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_merges', function (Blueprint $table) {
            $table->id();
            // The accounts as they were found, so the same ones are recognised again.
            $table->string('group_key', 40)->index();
            $table->string('person');
            // Null when HRD decided these are different people.
            $table->string('kept_email')->nullable();
            $table->unsignedInteger('registrations')->default(0);
            // Encrypted: it holds password hashes.
            $table->mediumText('undo')->nullable();
            $table->string('decided_by', 64);
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_merges');
    }
};
