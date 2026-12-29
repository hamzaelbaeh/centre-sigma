<?php
namespace App\Services;

use App\Http\Controllers\DashboardController;
use App\Models\Payment;
use App\Models\Student;

/** Text of the detailed invoice sent as a picture (فصحى): months with their subjects, totals once. Drawn in the browser. */
class InvoiceImage
{
    public static function data(Student $student): array
    {
        $months = Payment::where('student_id', $student->id)->notCancelled()->where('type', 'Mensualité')->orderBy('periode')->orderBy('id')->get()
            ->map(function ($p) {
                $rows = collect($p->details ?? [])->filter(fn ($l) => is_array($l) && !empty($l['subject']) && empty($l['skip']) && (float) ($l['amount'] ?? 0) > 0)
                    ->map(fn ($l) => ['name' => $l['subject'], 'note' => self::note($l, (string) $p->periode), 'amount' => (float) $l['amount']])->values();
                // old or hand-changed invoice whose lines do not give its amount: only the amount is sure
                if (abs($rows->sum('amount') - (float) $p->montant) > 0.05) $rows = collect([['name' => 'واجب الشهر', 'note' => '', 'amount' => (float) $p->montant]]);
                return ['id' => $p->id, 'label' => $p->periode ? MonthlyReport::monthLabel($p->periode) : 'بلا شهر', 'open' => $p->restant > 0,
                    'due' => (float) $p->montant, 'paid' => (float) $p->paye, 'rows' => $rows->all()];
            })->values()->all();
        return ['name' => $student->full_name, 'matricule' => (string) $student->matricule,
            'level' => DashboardController::LEVELS_AR[$student->niveau_scolaire] ?? (string) $student->niveau_scolaire,
            'date' => now()->format('d/m/Y'), 'months' => $months];
    }

    private static function note(array $l, string $periode): string
    {
        $day = fn ($d) => (int) substr($d, 8, 2).' '.(MonthlyReport::MONTHS[(int) substr($d, 5, 2) - 1] ?? '');
        $from = $l['start_on'] ?? $l['from'] ?? null;
        $to = $l['stop_on'] ?? $l['to'] ?? null;
        $from = $from && $from > $periode.'-01' ? $from : null;
        if ((int) ($l['periods'] ?? 0) >= PeriodBilling::PERIODS) return 'شهر كامل';
        if ($from && $to) return 'من '.$day($from).' إلى '.$day($to);
        if ($from) return 'ابتداء من '.$day($from);
        return $to ? 'إلى غاية '.$day($to) : '';
    }
}
