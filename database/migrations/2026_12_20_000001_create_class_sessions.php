<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dated class sessions (a class meets on a given day, from/to a given hour), the attendance taken
 * in each session, and the link between a user account and a teacher (teachers only see their classes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->date('date');
            $table->time('debut');
            $table->time('fin');
            $table->string('salle')->nullable();
            $table->string('statut')->default('prevue'); // prevue | annulee
            $table->timestamp('attendance_taken_at')->nullable();
            $table->foreignId('attendance_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['class_id', 'date', 'debut'], 'class_session_unique');
            $table->index(['date', 'statut']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('class_session_id')->nullable()->after('subject_id')
                ->constrained('class_sessions')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('teacher_id')->nullable()->after('role')->constrained('teachers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('teacher_id');
        });
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_session_id');
        });
        Schema::dropIfExists('class_sessions');
    }
};
