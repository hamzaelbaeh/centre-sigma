<?php
namespace App\Observers;

use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use Illuminate\Database\Eloquent\Model;

/** Logs create / update / delete of the main records when a logged-in user makes them. */
class ActivityObserver
{
    /** Never stored: secrets and noise. */
    private const HIDDEN = ['password', 'remember_token', 'updated_at', 'created_at', 'vapid_private'];

    public function created(Model $m): void { $this->log('created', $m, $this->snapshot($m)); }

    public function updated(Model $m): void
    {
        $changes = [];
        foreach ($m->getChanges() as $field => $new) {
            if (in_array($field, self::HIDDEN, true)) continue;
            $old = $m->getOriginal($field);
            if ($this->same($old, $new)) continue;
            $changes[$field] = [$this->short($old), $this->short($new)];
        }
        if ($changes) $this->log('updated', $m, $changes);
    }

    public function deleted(Model $m): void { $this->log('deleted', $m, $this->snapshot($m)); }

    private function log(string $action, Model $m, array $changes): void
    {
        if (! auth()->check()) return; // seeders, artisan, scheduler
        ActivityLog::record($action, class_basename($m), $m->getKey(), self::label($m), $changes);
    }

    /** Values worth keeping for a created / deleted record (no empty fields). */
    private function snapshot(Model $m): array
    {
        $out = [];
        foreach ($m->getAttributes() as $field => $v) {
            if (in_array($field, self::HIDDEN, true) || $field === $m->getKeyName() || $v === null || $v === '') continue;
            $out[$field] = [null, $this->short($v)];
        }
        return $out;
    }

    public static function label(Model $m): string
    {
        try {
            if ($m instanceof Payment) return trim(($m->student?->full_name ?? '').' — '.$m->periode);
            if ($m instanceof PaymentTransaction) return trim(($m->payment?->student?->full_name ?? '').' — '.($m->payment?->periode ?? '').' — '.$m->montant.' DH');
            if ($m instanceof \App\Models\ClassSession) return trim(($m->schoolClass?->nom ?? '').' — '.optional($m->date)->format('d/m/Y').' '.substr((string) $m->debut, 0, 5));
            if ($m instanceof \App\Models\TimetableSlot) return trim(($m->schoolClass?->nom ?? '').' — '.__($m->jour ?? '').' '.substr((string) $m->debut, 0, 5));
            if ($m instanceof \App\Models\User) return $m->name.' ('.$m->username.')';
            foreach (['full_name', 'nom', 'name', 'description', 'categorie'] as $a) {
                $v = $m->getAttribute($a);
                if (is_string($v) && trim($v) !== '') return trim($v);
            }
        } catch (\Throwable $e) {
        }
        return '#'.$m->getKey();
    }

    private function same($a, $b): bool
    {
        if (is_numeric($a) && is_numeric($b)) return (float) $a === (float) $b;
        return (string) $this->short($a) === (string) $this->short($b);
    }

    private function short($v)
    {
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d H:i');
        if (is_bool($v)) return $v ? 1 : 0;
        if (is_array($v) || is_object($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
        return is_string($v) && mb_strlen($v) > 120 ? mb_substr($v, 0, 120).'…' : $v;
    }
}
