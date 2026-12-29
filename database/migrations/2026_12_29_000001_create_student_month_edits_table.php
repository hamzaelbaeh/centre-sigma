<?php
use App\Services\StudentMonths;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { StudentMonths::createTable(); }
    public function down(): void { Schema::dropIfExists('student_month_edits'); }
};
