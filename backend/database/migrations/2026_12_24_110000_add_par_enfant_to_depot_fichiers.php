<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** DEP-03 : distingue durablement un dépôt d'enfant d'un fichier d'adulte (dont le compte a pu être supprimé). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depot_fichiers', function (Blueprint $table) {
            $table->boolean('par_enfant')->default(false);
        });

        // Dépôts d'enfants existants : rattachés à un enfant, ou sans auteur depuis l'arrivée du casier.
        DB::table('depot_fichiers')->whereNull('depose_par')
            ->where(fn ($q) => $q->whereNotNull('enfant_id')->orWhere('created_at', '>=', '2026-12-24'))
            ->update(['par_enfant' => true]);
    }

    public function down(): void
    {
        Schema::table('depot_fichiers', function (Blueprint $table) {
            $table->dropColumn('par_enfant');
        });
    }
};
