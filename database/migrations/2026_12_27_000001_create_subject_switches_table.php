<?php
use App\Services\SubjectSwitches;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { SubjectSwitches::createTable(); }
    public function down(): void { Schema::dropIfExists('subject_switches'); }
};
