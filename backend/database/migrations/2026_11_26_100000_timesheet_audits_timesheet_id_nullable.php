<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** TS-09 : la trace d'une suppression par la direction doit survivre à la ligne supprimée (timesheet_id mis à NULL). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timesheet_audits', fn (Blueprint $t) => $t->dropForeign(['timesheet_id']));
        Schema::table('timesheet_audits', fn (Blueprint $t) => $t->unsignedBigInteger('timesheet_id')->nullable()->change());
        Schema::table('timesheet_audits', fn (Blueprint $t) => $t->foreign('timesheet_id')->references('id')->on('timesheets')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('timesheet_audits', fn (Blueprint $t) => $t->dropForeign(['timesheet_id']));
        Schema::table('timesheet_audits', fn (Blueprint $t) => $t->unsignedBigInteger('timesheet_id')->nullable(false)->change());
        Schema::table('timesheet_audits', fn (Blueprint $t) => $t->foreign('timesheet_id')->references('id')->on('timesheets')->cascadeOnDelete());
    }
};
