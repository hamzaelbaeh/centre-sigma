<?php
namespace App\Services;

use App\Http\Controllers\DashboardController;
use App\Models\Attendance;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Student;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ready-made WhatsApp messages to parents (unpaid reminder, absence notice), in Darija or French.
 * Nothing is sent automatically: we build a wa.me link with the text, the user presses "send"
 * in WhatsApp, and we log the click so the screens can show "sent on dd/mm".
 */
class WhatsApp
{
    public const KINDS = ['unpaid', 'absence'];
    public const LANGS = ['ar', 'fr'];

    /** Default texts. Placeholders: Arabic and French names both work in every text (see render()). */
    public const DEFAULTS = [
        'unpaid_ar' => "السلام عليكم،\nمعاكم {المركز}.\nكنفكروكم بلي واجب {الشهر} ديال {التلميذ} باقي ما تخلصش، والمبلغ الباقي هو {المبلغ} درهم.\nشكرا على تفهمكم.",
        'unpaid_fr' => "Bonjour,\nIci {centre}.\nNous vous rappelons que les frais de {mois} de {eleve} ne sont pas encore réglés. Montant restant : {montant} DH.\nMerci de votre compréhension.",
        'absence_ar' => "السلام عليكم،\nمعاكم {المركز}.\nكنعلموكم بغياب {التلميذ} نهار {التاريخ} فحصة {المادة}.\nشكرا.",
        'absence_fr' => "Bonjour,\nIci {centre}.\nNous vous informons de l'absence de {eleve} le {date} au cours de {matiere}.\nMerci.",
    ];

    /** Arabic placeholder => French placeholder (same value). */
    public const VARS = [
        'المركز' => 'centre', 'التلميذ' => 'eleve', 'المبلغ' => 'montant', 'الشهر' => 'mois',
        'التاريخ' => 'date', 'المادة' => 'matiere',
    ];

    public const MONTHS_FR = [1=>'janvier',2=>'février',3=>'mars',4=>'avril',5=>'mai',6=>'juin',7=>'juillet',8=>'août',9=>'septembre',10=>'octobre',11=>'novembre',12=>'décembre'];

    private static bool $ready = false;

    /** Creates the two small tables on first use (the live server does not run migrations by itself). */
    public static function ensureTables(bool $force = false): void
    {
        if (self::$ready && !$force) return;
        if (!Schema::hasTable('message_templates')) {
            Schema::create('message_templates', function (Blueprint $t) {
                $t->id();
                $t->string('cle', 40)->unique();
                $t->text('texte');
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('whatsapp_logs')) {
            Schema::create('whatsapp_logs', function (Blueprint $t) {
                $t->id();
                $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $t->unsignedBigInteger('attendance_id')->nullable()->index();
                $t->string('kind', 20);
                $t->string('lang', 2);
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
                $t->index(['student_id', 'kind']);
            });
        }
        self::$ready = true;
    }

    // ---------------- templates ----------------

    public static function template(string $key): string
    {
        self::ensureTables();
        $saved = DB::table('message_templates')->where('cle', $key)->value('texte');
        return (is_string($saved) && trim($saved) !== '') ? $saved : self::DEFAULTS[$key];
    }

    /** All four texts as shown in the settings form (saved text, or the default). */
    public static function templates(): array
    {
        $out = [];
        foreach (array_keys(self::DEFAULTS) as $k) $out[$k] = self::template($k);
        return $out;
    }

    /** Save texts; an empty text (or one equal to the default) goes back to the default. */
    public static function saveTemplates(array $texts): void
    {
        self::ensureTables();
        foreach (array_keys(self::DEFAULTS) as $k) {
            $t = str_replace("\r\n", "\n", trim((string) ($texts[$k] ?? '')));
            if ($t === '' || $t === self::DEFAULTS[$k]) {
                DB::table('message_templates')->where('cle', $k)->delete();
            } else {
                DB::table('message_templates')->updateOrInsert(['cle' => $k], ['texte' => $t, 'updated_at' => now(), 'created_at' => now()]);
            }
        }
    }

    public static function render(string $text, array $values): string
    {
        $map = [];
        foreach (self::VARS as $ar => $fr) {
            $v = (string) ($values[$fr] ?? '');
            $map['{'.$ar.'}'] = $v;
            $map['{'.$fr.'}'] = $v;
        }
        return strtr($text, $map);
    }

    // ---------------- phone & link ----------------

    /** The number to write to: first parent with a phone, else the student's own phone. */
    public static function phone(Student $student): ?string
    {
        $p = $student->parents->pluck('telephone')->filter()->first(); // uses eager-loaded parents when present
        return $p ?: ($student->telephone ?: null);
    }

    public static function hasPhone(Student $student): bool
    {
        return DashboardController::waLink(self::phone($student)) !== null;
    }

    /** ['ar' => url, 'fr' => url] for the buttons partial, or [] when there is no usable number. */
    public static function unpaidButtons(Student $student): array
    {
        if (!self::hasPhone($student)) return [];
        return ['ar' => route('whatsapp.unpaid', [$student, 'ar']), 'fr' => route('whatsapp.unpaid', [$student, 'fr'])];
    }

    public static function absenceButtons(Attendance $a): array
    {
        if (!$a->student || !self::hasPhone($a->student)) return [];
        return ['ar' => route('whatsapp.absence', [$a, 'ar']), 'fr' => route('whatsapp.absence', [$a, 'fr'])];
    }

    public static function link(?string $phone, string $text = ''): ?string
    {
        $base = DashboardController::waLink($phone);
        if (!$base) return null;
        return $text === '' ? $base : $base.'?text='.rawurlencode($text);
    }

    // ---------------- messages ----------------

    /** Open invoices of the student up to the current month (not yet-to-come advance months). */
    public static function openInvoices(Student $student)
    {
        return Payment::where('student_id', $student->id)->activeDue()
            ->where('periode', '<=', now()->format('Y-m'))
            ->orderBy('periode')->get();
    }

    public static function unpaidText(Student $student, string $lang): ?string
    {
        $open = self::openInvoices($student);
        if ($open->isEmpty()) return null;
        $months = $open->pluck('periode')->filter()->unique()->map(fn ($p) => self::monthLabel($p, $lang))->values()->all();
        $mois = $months[0] ?? '';
        if (count($months) > 1) {
            $mois = implode($lang === 'ar' ? '، ' : ', ', array_slice($months, 0, -1))
                .($lang === 'ar' ? ' و ' : ' et ').end($months);
        }
        return self::render(self::template('unpaid_'.$lang), [
            'centre' => self::centre(), 'eleve' => $student->full_name,
            'montant' => self::money($open->sum(fn ($p) => $p->restant)), 'mois' => $mois,
        ]);
    }

    public static function absenceText(Attendance $a, string $lang): string
    {
        $a->loadMissing(['student', 'subject', 'schoolClass']);
        return self::render(self::template('absence_'.$lang), [
            'centre' => self::centre(), 'eleve' => $a->student?->full_name,
            'date' => $a->date?->format('d/m/Y'),
            'matiere' => $a->subject?->nom ?: ($a->schoolClass?->nom ?: ''),
        ]);
    }

    public static function log(Student $student, string $kind, string $lang, ?int $attendanceId = null): void
    {
        self::ensureTables();
        DB::table('whatsapp_logs')->insert([
            'student_id' => $student->id, 'attendance_id' => $attendanceId, 'kind' => $kind, 'lang' => $lang,
            'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Last unpaid reminder per student: [student_id => Carbon]. */
    public static function lastUnpaid(iterable $studentIds): array
    {
        self::ensureTables();
        $ids = collect($studentIds)->filter()->unique()->values();
        if ($ids->isEmpty()) return [];
        return DB::table('whatsapp_logs')->where('kind', 'unpaid')->whereIn('student_id', $ids)
            ->groupBy('student_id')->selectRaw('student_id, max(created_at) as at')->pluck('at', 'student_id')
            ->map(fn ($d) => Carbon::parse($d))->all();
    }

    /** Last absence notice per attendance row: [attendance_id => Carbon]. */
    public static function lastAbsence(iterable $attendanceIds): array
    {
        self::ensureTables();
        $ids = collect($attendanceIds)->filter()->unique()->values();
        if ($ids->isEmpty()) return [];
        return DB::table('whatsapp_logs')->where('kind', 'absence')->whereIn('attendance_id', $ids)
            ->groupBy('attendance_id')->selectRaw('attendance_id, max(created_at) as at')->pluck('at', 'attendance_id')
            ->map(fn ($d) => Carbon::parse($d))->all();
    }

    // ---------------- helpers ----------------

    public static function monthLabel(string $periode, string $lang): string
    {
        if ($lang === 'ar') return DashboardController::monthLabel($periode);
        $c = Carbon::createFromFormat('Y-m-d', $periode.'-01');
        return self::MONTHS_FR[(int) $c->month].' '.$c->year;
    }

    private static function centre(): string
    {
        return (string) (Setting::current()->nom_etablissement ?? '');
    }

    private static function money(float $v): string
    {
        return abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', ' ') : number_format($v, 2, ',', ' ');
    }
}
