<?php
namespace App\Services;

use App\Models\ParentGuardian;
use App\Models\Student;

/**
 * Monthly price per subject, set by the owner (2026-12-17):
 *  - Primary: one subject 150; two subjects or more 100 each; a pupil with a brother/sister at the centre 100 each.
 *  - Collège: one subject 150; two subjects or more 130 each; a pupil with a brother/sister (any level) 130 each.
 *  - Other levels (lycée...): no rule, the subject's own price is kept.
 *  - A family with 4 subjects or more gets a discount decided by hand: the system only shows a note.
 * The rule only suggests prices in the forms; the price saved on the student stays the one typed.
 */
class PricingRules
{
    public const RULES = [
        'primaire' => ['single' => 150.0, 'multi' => 100.0],
        'college'  => ['single' => 150.0, 'multi' => 130.0],
    ];

    /** Family size (subjects) from which the owner sets a discount by hand. */
    public const FAMILY_NOTE_FROM = 4;

    public static function group(?string $niveau): ?string
    {
        $n = mb_strtolower((string) $niveau);
        if (str_contains($n, 'primaire')) return 'primaire';
        if (str_contains($n, 'collège') || str_contains($n, 'college')) return 'college';
        return null;
    }

    /** Suggested monthly price of one subject, or null when the level has no rule. */
    public static function price(?string $niveau, int $subjects, bool $hasSibling): ?float
    {
        $g = self::group($niveau);
        if (!$g) return null;
        $r = self::RULES[$g];
        return ($subjects >= 2 || $hasSibling) ? $r['multi'] : $r['single'];
    }

    /** Active brothers/sisters (students sharing a parent), without $exceptId. */
    public static function siblingsOf(array $parentIds, ?int $exceptId = null)
    {
        $parentIds = array_values(array_filter(array_map('intval', $parentIds)));
        if (!$parentIds) return collect();
        return Student::with('subjects')
            ->where('statut', 'Actif')
            ->whereHas('parents', fn ($q) => $q->whereIn('parents.id', $parentIds))
            ->when($exceptId, fn ($q) => $q->where('students.id', '!=', $exceptId))
            ->orderBy('nom')->get();
    }

    /** Data for the forms: the rules (JSON) and, for a parent, the brothers/sisters and their subjects. */
    public static function siblingsPayload(array $parentIds, ?int $exceptId = null): array
    {
        return self::siblingsOf($parentIds, $exceptId)->map(fn (Student $s) => [
            'id' => $s->id, 'nom' => $s->full_name, 'niveau' => $s->niveau_scolaire,
            'subjects' => $s->subjects->count(),
        ])->values()->all();
    }

    /** Total subjects of the whole family of $student (active children only). */
    public static function familySubjects(Student $student): int
    {
        $student->loadMissing('parents', 'subjects');
        $own = $student->statut === 'Actif' ? $student->subjects->count() : 0;
        return $own + self::siblingsOf($student->parents->pluck('id')->all(), $student->id)
            ->sum(fn (Student $s) => $s->subjects->count());
    }

    /** Expected price of each subject of an existing student: [subject_id => price] (empty when no rule). */
    public static function expectedFor(Student $student): array
    {
        $student->loadMissing('parents', 'subjects');
        $hasSibling = self::siblingsOf($student->parents->pluck('id')->all(), $student->id)->isNotEmpty();
        $p = self::price($student->niveau_scolaire, $student->subjects->count(), $hasSibling);
        if ($p === null) return [];
        return $student->subjects->mapWithKeys(fn ($s) => [$s->id => $p])->all();
    }
}
