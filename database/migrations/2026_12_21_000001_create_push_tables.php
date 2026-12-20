<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('endpoint');
            $t->string('endpoint_hash', 64)->unique();
            $t->string('p256dh');
            $t->string('auth');
            $t->string('user_agent')->nullable();
            $t->timestamp('last_ok_at')->nullable();
            $t->timestamps();
        });
        Schema::create('push_log', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique(); // e.g. s123-2h, w5-2026-52
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('settings', function (Blueprint $t) {
            $t->string('vapid_public')->nullable();
            $t->text('vapid_private')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn(['vapid_public', 'vapid_private']));
        Schema::dropIfExists('push_log');
        Schema::dropIfExists('push_subscriptions');
    }
};
