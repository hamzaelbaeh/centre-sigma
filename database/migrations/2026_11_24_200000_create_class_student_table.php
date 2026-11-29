<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('class_student')) {
            Schema::create('class_student', function (Blueprint $table) {
                $table->id();
                $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['class_id', 'student_id']);
            });
        }
        if (Schema::hasColumn('students', 'class_id')) {
            $rows = DB::table('students')->whereNotNull('class_id')->get(['id', 'class_id']);
            $now = now();
            foreach ($rows as $r) {
                $exists = DB::table('class_student')
                    ->where('class_id', $r->class_id)
                    ->where('student_id', $r->id)
                    ->exists();
                if (! $exists) {
                    DB::table('class_student')->insert([
                        'class_id' => $r->class_id,
                        'student_id' => $r->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_student');
    }
};
