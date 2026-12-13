<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Réclamations des étudiants sur une note publiée : une seule par note. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reclamations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etudiant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('note_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('motif');
            $table->enum('statut', ['en_attente', 'acceptee', 'rejetee'])->default('en_attente')->index();
            $table->text('reponse')->nullable();
            // Note avant et après traitement (null = absence).
            $table->decimal('ancienne_valeur', 5, 2)->nullable();
            $table->boolean('ancienne_absence')->default(false);
            $table->decimal('nouvelle_valeur', 5, 2)->nullable();
            // Résultats publiés recalculés : ancienne et nouvelle moyenne, décision.
            $table->json('rectification')->nullable();
            $table->foreignId('traitee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traitee_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reclamations');
    }
};
