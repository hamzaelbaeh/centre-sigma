<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Period billing: a class is "active" (its students are invoiced) only once it has a start date.
 * Schema only — NO data is set here. Existing classes stay NULL (= not active) until date_debut is filled in
 * (see docs/period-billing-date-debut.sql, to run only after approval).
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('classes', 'date_debut')) {
            Schema::table('classes', function (Blueprint $t) {
                $t->date('date_debut')->nullable()->after('capacite');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('classes', 'date_debut')) {
            Schema::table('classes', fn (Blueprint $t) => $t->dropColumn('date_debut'));
        }
    }
};
