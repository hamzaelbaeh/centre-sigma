<?php

use App\Services\ClassNiveaux;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('class_levels')) {
            Schema::create('class_levels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
                $table->string('niveau');
                $table->timestamps();
                $table->unique(['class_id', 'niveau']);
            });
        }

        $now = now();
        $classes = DB::table('classes')->orderBy('id')->get(['id', 'nom', 'niveau']);
        foreach ($classes as $c) {
            if (DB::table('class_levels')->where('class_id', $c->id)->exists()) {
                continue;
            }
            $studentLevels = DB::table('class_student')
                ->join('students', 'students.id', '=', 'class_student.student_id')
                ->where('class_student.class_id', $c->id)
                ->whereNotNull('students.niveau_scolaire')
                ->where('students.niveau_scolaire', '!=', '')
                ->distinct()
                ->pluck('students.niveau_scolaire')
                ->all();
            $levels = ClassNiveaux::suggested($c->niveau, $studentLevels);
            foreach ($levels as $niveau) {
                DB::table('class_levels')->insert([
                    'class_id' => $c->id,
                    'niveau' => $niveau,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            echo sprintf(
                "class_levels seeded #%d %s | field=%s | students=%s | set=%s\n",
                $c->id,
                $c->nom,
                json_encode($c->niveau, JSON_UNESCAPED_UNICODE),
                json_encode(ClassNiveaux::ordered($studentLevels), JSON_UNESCAPED_UNICODE),
                json_encode($levels, JSON_UNESCAPED_UNICODE)
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_levels');
    }
};
