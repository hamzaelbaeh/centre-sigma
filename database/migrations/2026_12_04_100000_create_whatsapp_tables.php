<?php

use App\Services\WhatsApp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        WhatsApp::ensureTables(true); // same definition as the runtime fallback
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_logs');
        Schema::dropIfExists('message_templates');
    }
};
