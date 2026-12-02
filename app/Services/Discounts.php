<?php
namespace App\Services;

use App\Models\Student;
use App\Models\StudentPriceOverride;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discounts = a lower monthly price for one subject of one student.
 *  - permanent: the student's subject price (student_subject.prix) is changed;
 *  - one month: a price override for that subject and that month only (student_price_overrides).
 * Invoices only show the price used (never "normal price − discount"). Existing invoices never change by themselves.
 */
class Discounts
{
    private static ?bool $ready = null;

    /** The host runs no migrations on deploy: create the table on first use when it is missing. */
    public static function ensureTable(): bool
    {
        if (self::$ready) return true;
        if (!Schema::hasTable('student_price_overrides')) {
            Schema::create('student_price_overrides', function (Blueprint $t) {
                $t->id();
                $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
                $t->string('periode', 7);
                $t->decimal('prix', 10, 2);
                $t->timestamps();
                $t->unique(['student_id', 'subject_id', 'periode']);
            });
        }
        return self::$ready = true;
    }

    /** One-month prices of a student: [subject_id => prix] for $periode. */
    public static function monthPrices(Student $student, string $periode): array
    {
        self::ensureTable();
        return StudentPriceOverride::where('student_id', $student->id)->where('periode', $periode)
            ->pluck('prix', 'subject_id')->map(fn ($p) => (float) $p)->all();
    }

    public static function overrides(Student $student)
    {
        self::ensureTable();
        return StudentPriceOverride::with('subject')->where('student_id', $student->id)->orderByDesc('periode')->get();
    }

    /** Apply one-month prices to a [subject_id => prix] map (only for subjects the student has). */
    public static function apply(Student $student, string $periode, array $subjects): array
    {
        foreach (self::monthPrices($student, $periode) as $sid => $prix) {
            if (array_key_exists($sid, $subjects)) $subjects[$sid] = $prix;
        }
        return $subjects;
    }

    public static function setMonthPrice(Student $student, int $subjectId, string $periode, float $prix): void
    {
        self::ensureTable();
        StudentPriceOverride::updateOrCreate(
            ['student_id' => $student->id, 'subject_id' => $subjectId, 'periode' => $periode],
            ['prix' => round($prix, 2)]
        );
    }
}
