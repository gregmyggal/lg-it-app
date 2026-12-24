<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** DEP-02 T2 : liste des enfants d'une classe, ouvertures du dépôt (code) et vérification des fichiers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classe_enfants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->string('prenom', 40);
            $table->string('avatar', 20);
            // NULL = l'enfant choisira ses 2 images à sa prochaine visite.
            $table->string('images_hash')->nullable();
            $table->unsignedTinyInteger('echecs')->default(0);
            $table->timestamps();
        });

        Schema::create('depot_ouvertures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_session_id')->unique()->constrained('course_sessions')->cascadeOnDelete();
            $table->string('code_hash', 64)->index();
            $table->text('code_chiffre');
            $table->timestamp('ferme_le')->nullable();
            $table->foreignId('ouvert_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('depot_fichiers', function (Blueprint $table) {
            $table->foreignId('enfant_id')->nullable()->constrained('classe_enfants')->nullOnDelete();
            $table->timestamp('valide_le')->nullable();
        });

        // Les fichiers existants ont été déposés par des adultes : ils sont déjà vérifiés.
        DB::table('depot_fichiers')->update(['valide_le' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('depot_fichiers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('enfant_id');
            $table->dropColumn('valide_le');
        });
        Schema::dropIfExists('depot_ouvertures');
        Schema::dropIfExists('classe_enfants');
    }
};
