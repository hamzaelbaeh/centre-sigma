<?php

use App\Models\ActivityLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        ActivityLog::ensureTable();
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
