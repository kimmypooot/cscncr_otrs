<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The rest of the Commission's form. Nullable: answers sent before this have none. */
return new class extends Migration
{
    private const RATINGS = [
        'design_objectives', 'design_needs', 'design_relevance', 'design_pace',
        'materials_clear', 'materials_methods', 'materials_activities', 'materials_platform',
        'administration_environment', 'administration_information', 'administration_needs', 'administration_communication',
        'application_confidence', 'application_commitment',
    ];

    private const TEXTS = ['design_comments', 'materials_comments', 'administration_comments'];

    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            foreach (self::RATINGS as $column) {
                $table->unsignedTinyInteger($column)->nullable();
            }
            foreach (self::TEXTS as $column) {
                $table->text($column)->nullable();
            }
            $table->json('application_barriers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', fn (Blueprint $table) => $table->dropColumn([...self::RATINGS, ...self::TEXTS, 'application_barriers']));
    }
};
