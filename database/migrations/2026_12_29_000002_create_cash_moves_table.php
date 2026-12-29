<?php
use App\Models\CashMove;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { CashMove::createTable(); }
    public function down(): void { Schema::dropIfExists('cash_moves'); }
};
