<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Who recorded each cash entry (each user's "cash register"). PaymentTransaction::ensureUserColumn() adds it too
// on hosts that run no migrations.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('payment_transactions', 'user_id')) {
            Schema::table('payment_transactions', function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_transactions', 'user_id')) {
            Schema::table('payment_transactions', function (Blueprint $t) {
                $t->dropIndex(['user_id']);
                $t->dropColumn('user_id');
            });
        }
    }
};
