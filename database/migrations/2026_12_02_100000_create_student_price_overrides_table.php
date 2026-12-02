<?php

use App\Services\Discounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Discounts::ensureTable(); // same definition as the runtime fallback
    }

    public function down(): void
    {
        Schema::dropIfExists('student_price_overrides');
    }
};
