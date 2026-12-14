<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Date d'envoi du rappel aux étudiants : un seul rappel automatique par examen. */
    public function up(): void
    {
        Schema::table('examens', function (Blueprint $table) {
            $table->timestamp('rappel_envoye_at')->nullable()->after('statut');
        });
    }

    public function down(): void
    {
        Schema::table('examens', function (Blueprint $table) {
            $table->dropColumn('rappel_envoye_at');
        });
    }
};
