<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'activité : qui a modifié une note, une décision ou une session,
 * et quand. Lignes ajoutées seulement, jamais modifiées ni supprimées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_activites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Nom et rôle recopiés : l'entrée reste lisible si le compte est supprimé.
            $table->string('auteur', 160)->nullable();
            $table->string('role', 30)->nullable();
            $table->string('categorie', 20)->index();
            $table->string('action', 40)->index();
            $table->string('description', 500);
            $table->nullableMorphs('sujet');
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_activites');
    }
};
