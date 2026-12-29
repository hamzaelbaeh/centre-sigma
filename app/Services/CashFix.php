<?php
namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A payment typed wrong: wrong amount, or money received by someone else. The old line is never changed: lines
 * «تصحيح #id: …» are added on the same day, so the history and every user's cash register stay right.
 */
class CashFix
{
    private const MARK = 'تصحيح #';

    /** The student's payments after their corrections, newest first. */
    public static function lines(int $studentId): Collection
    {
        PaymentTransaction::ensureUserColumn();
        $all = PaymentTransaction::with(['payment', 'user'])->whereHas('payment', fn ($q) => $q->where('student_id', $studentId))
            ->orderByDesc('date')->orderByDesc('id')->get();
        $fixes = $all->filter(fn ($t) => self::rootId($t) !== null)->groupBy(fn ($t) => self::rootId($t));
        return $all->filter(fn ($t) => self::rootId($t) === null)->map(function ($t) use ($fixes) {
            $group = collect([$t])->merge($fixes[$t->id] ?? []);
            $holder = $group->groupBy('user_id')->first(fn ($g) => $g->sum('montant') > 0.004)?->first() ?? $t;
            return ['t' => $t, 'montant' => round((float) $group->sum('montant'), 2), 'user' => $holder->user, 'fixed' => $group->count() > 1,
                'fixable' => (float) $t->montant > 0];
        })->values();
    }

    private static function rootId(PaymentTransaction $t): ?int
    {
        return preg_match('/^'.self::MARK.'(\d+):/u', (string) $t->reference, $m) ? (int) $m[1] : null;
    }

    /** What was really received, and by whom (null = who has it now). */
    public static function fix(PaymentTransaction $t, float $amount, ?int $userId, string $reason): void
    {
        PaymentTransaction::ensureUserColumn();
        DB::transaction(function () use ($t, $amount, $userId, $reason) {
            $p = Payment::whereKey($t->payment_id)->lockForUpdate()->firstOrFail();
            if (self::rootId($t) !== null || (float) $t->montant <= 0) self::fail('هاد السطر ديجا تصحيح، ما كيتصلحش.');
            $mark = self::MARK.$t->id.':';
            $group = PaymentTransaction::where('payment_id', $p->id)->where(fn ($q) => $q->whereKey($t->id)->orWhere('reference', 'like', $mark.'%'))->get();
            $delta = round($amount - (float) $group->sum('montant'), 2);
            $byUser = $group->groupBy(fn ($x) => (int) $x->user_id)->map(fn ($g) => round((float) $g->sum('montant'), 2));
            $userId ??= (int) ($byUser->search(fn ($v) => $v > 0.004) ?: $t->user_id);
            $moves = $byUser->map(fn ($v) => -$v);
            $moves[$userId] = round($amount - ($byUser[$userId] ?? 0), 2);
            $moves = $moves->filter(fn ($v) => abs($v) > 0.004);
            if ($moves->isEmpty()) self::fail('ما تبدل والو: نفس المبلغ ونفس الشخص.');
            foreach ($moves as $uid => $v) {
                $line = new PaymentTransaction(['payment_id' => $p->id, 'date' => $t->date->toDateString(), 'montant' => $v, 'mode' => $t->mode,
                    'reference' => $mark.' '.$reason, 'user_id' => $uid ?: null]);
                // money from before the "who received it" column belongs to nobody: keep it so
                $uid ? $line->save() : PaymentTransaction::withoutEvents(fn () => $line->save());
            }
            if (abs($delta) > 0.004) self::applyTo($p, $delta);
        });
    }

    /** The invoice (or the credit) follows the money. */
    private static function applyTo(Payment $p, float $delta): void
    {
        $credit = $p->type === 'Acompte' ? $p : null;
        if ($p->statut === 'Annulé') {     // its money became a credit when it was cancelled
            $credit = Payment::where('student_id', $p->student_id)->where('type', 'Acompte')->where('statut', '!=', 'Annulé')->lockForUpdate()->get()
                ->first(fn ($a) => (int) ($a->details['payment_id'] ?? 0) === $p->id) ?? self::fail('ما لقيناش الرصيد ديال هاد الفاتورة الملغية.');
            $p->update(['paye' => max(0, round((float) $p->paye + $delta, 2))]);
        }
        if ($credit) {
            $new = round((float) $credit->credit_out + $delta, 2);
            if ($new < -0.004) self::fail('هاد الرصيد تحيد منو من قبل، ما يمكنش ينقص بهاد القدر.');
            $credit->update(['montant' => $new, 'paye' => $new, 'full_amount' => $new, 'credit_out' => $new]);
        } elseif ($delta > 0) {
            if ($delta > $p->restant + 0.004) self::fail('باقي فهاد الشهر غير '.self::dh($p->restant).' درهم. الزايد سجلو كتسبيق.');
            $p->paye = round((float) $p->paye + $delta, 2);
            $p->refreshStatut();
        } else {
            $extra = min(-$delta, (float) $p->credit_out);     // the part that had become credit goes first
            $p->credit_out = round((float) $p->credit_out - $extra, 2);
            $p->paye = round((float) $p->paye + $delta + $extra, 2);
            if ((float) $p->paye < (float) $p->credit_in - 0.004) self::fail('ما يمكنش: هاد الشهر تخلص جزء منو من الرصيد.');
            $p->refreshStatut();
            $p->save();
        }
        // the credit that is gone had already paid another month: spread what is left again
        $live = Payment::where('student_id', $p->student_id)->where('statut', '!=', 'Annulé');
        if ((float) (clone $live)->sum('credit_out') < (float) $live->sum('credit_in') - 0.004) PeriodBilling::rebalanceCredit($p->student);
    }

    private static function dh(float $v): string { return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ','); }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['montant' => $message]);
    }
}
