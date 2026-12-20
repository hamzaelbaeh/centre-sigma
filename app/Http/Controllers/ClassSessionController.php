<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TimetableSlot;
use App\Services\SessionBilling;
use App\Services\SessionReminders;
use App\Services\TimetableSnapshot;
use App\Services\WhatsApp;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Dated class sessions, their attendance, and the reminders page. */
class ClassSessionController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $classes = $user->visibleClasses()->get();
        $classId = $request->integer('class_id') ?: null;
        if ($classId && ! $classes->contains('id', $classId)) $classId = null;

        $week = $this->weekStart($request->get('semaine'));
        $sessions = ClassSession::with(['schoolClass', 'subject', 'teacher'])
            ->visibleTo($user)
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->whereDate('date', '>=', $week->toDateString())
            ->whereDate('date', '<=', $week->copy()->addDays(6)->toDateString())
            ->orderBy('date')->orderBy('debut')->get();

        $teachers = Teacher::where('statut', 'Actif')->orderBy('nom')->get();
        $now = ClassSession::localNow();
        return view('sessions.index', compact('classes', 'classId', 'week', 'sessions', 'teachers', 'now'));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'class_id' => 'required|exists:classes,id',
            'date' => 'required|date',
            'debut' => 'required|date_format:H:i',
            'fin' => 'required|date_format:H:i|after:debut',
            'teacher_id' => 'nullable|exists:teachers,id',
            'salle' => 'nullable|string|max:100',
        ]);
        $class = $user->visibleClasses()->whereKey($data['class_id'])->firstOrFail();
        if (ClassSession::where('class_id', $class->id)->whereDate('date', $data['date'])->where('debut', 'like', $data['debut'].'%')->exists()) {
            return back()->withInput()->withErrors(['date' => 'كاينة حصة ديال هاد القسم فنفس النهار ونفس الساعة.']);
        }
        $session = ClassSession::create([
            'class_id' => $class->id,
            'subject_id' => $class->subject?->id,
            'teacher_id' => $user->isTeacher() ? $user->teacher_id : ($data['teacher_id'] ?? $class->teacher_id),
            'date' => $data['date'],
            'debut' => $data['debut'],
            'fin' => $data['fin'],
            'salle' => $data['salle'] ?? $class->salle,
            'statut' => ClassSession::PREVUE,
            'created_by' => $user->id,
        ]);

        if ($session->isOver()) {
            return redirect()->route('sessions.attendance', $session)
                ->with('success', 'تزادت الحصة. هاد الحصة فاتت: سجل الغياب ديالها دابا.');
        }
        return redirect()->route('sessions.index', ['class_id' => $class->id, 'semaine' => $this->weekStart($session->date->toDateString())->toDateString()])
            ->with('success', 'تزادت الحصة: '.$class->nom.' — '.$session->label());
    }

    /** Create the week's sessions from the weekly timetable (slots of the visible classes), skipping existing ones. */
    public function fromTimetable(Request $request)
    {
        $user = $request->user();
        $week = $this->weekStart($request->get('semaine'));
        $classIds = $user->visibleClasses()->pluck('id');
        if ($request->integer('class_id')) $classIds = $classIds->intersect([$request->integer('class_id')]);

        $created = 0;
        $slots = TimetableSlot::whereIn('class_id', $classIds)->get();
        foreach ($slots as $slot) {
            $idx = TimetableSnapshot::dayIndex($slot->jour);
            if ($idx === null || ! $slot->debut || ! $slot->fin) continue;
            $date = $week->copy()->addDays($idx)->toDateString();
            $debut = substr((string) $slot->debut, 0, 5);
            $class = SchoolClass::find($slot->class_id);
            if (! $class || ($class->date_debut && $class->date_debut->toDateString() > $date)) continue;
            if (ClassSession::where('class_id', $slot->class_id)->whereDate('date', $date)->where('debut', 'like', $debut.'%')->exists()) continue;
            ClassSession::create([
                'class_id' => $slot->class_id,
                'subject_id' => $slot->subject_id ?: $class->subject?->id,
                'teacher_id' => $slot->teacher_id ?: $class->teacher_id,
                'date' => $date,
                'debut' => $debut,
                'fin' => substr((string) $slot->fin, 0, 5),
                'salle' => $slot->salle ?: $class->salle,
                'statut' => ClassSession::PREVUE,
                'created_by' => $user->id,
            ]);
            $created++;
        }
        return back()->with('success', $created
            ? 'تزادو '.$created.' ديال الحصص من الجدول الأسبوعي.'
            : 'ما تزادت حتى حصة: يا إما ما كاين والو فالجدول الأسبوعي، يا إما الحصص ديجا كاينين.');
    }

    /**
     * Repeat a class's sessions on given weekdays and hours between two dates (skips existing ones and
     * days before the class start). Optionally, sessions already over count as recorded, so old weeks
     * entered after the fact do not fill the bell.
     */
    public function recurring(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'class_id' => 'required|exists:classes,id',
            'jours' => 'required|array|min:1',
            'jours.*' => 'integer|between:1,7',
            'debut' => 'required|date_format:H:i',
            'fin' => 'required|date_format:H:i|after:debut',
            'du' => 'required|date',
            'au' => 'required|date|after_or_equal:du',
            'passees_faites' => 'nullable|boolean',
        ]);
        $class = $user->visibleClasses()->whereKey($data['class_id'])->firstOrFail();
        $from = Carbon::parse($data['du'], ClassSession::TZ)->startOfDay();
        $to = Carbon::parse($data['au'], ClassSession::TZ)->startOfDay();
        if ($from->diffInDays($to) > 400) {
            return back()->withInput()->withErrors(['au' => 'المدة طويلة بزاف (أكثر من عام).']);
        }
        if ($class->date_debut && $from->lt($class->date_debut)) $from = Carbon::parse($class->date_debut->toDateString(), ClassSession::TZ);
        $jours = array_map('intval', $data['jours']);
        $markPast = $request->boolean('passees_faites');
        $now = ClassSession::localNow();

        $created = 0;
        $past = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            if (! in_array($d->dayOfWeekIso, $jours, true)) continue;
            $date = $d->toDateString();
            if (ClassSession::where('class_id', $class->id)->whereDate('date', $date)->where('debut', 'like', $data['debut'].'%')->exists()) continue;
            $session = ClassSession::create([
                'class_id' => $class->id,
                'subject_id' => $class->subject?->id,
                'teacher_id' => $user->isTeacher() ? $user->teacher_id : $class->teacher_id,
                'date' => $date,
                'debut' => $data['debut'],
                'fin' => $data['fin'],
                'salle' => $class->salle,
                'statut' => ClassSession::PREVUE,
                'created_by' => $user->id,
            ]);
            if ($markPast && $session->isOver($now)) {
                $session->update(['attendance_taken_at' => now()]);
                $past++;
            }
            $created++;
        }
        $msg = 'تبرمجو '.$created.' ديال الحصص لـ'.$class->nom.'.';
        if ($past) $msg .= ' منهم '.$past.' فاتو وتحسبو مسجلين.';
        return redirect()->route('sessions.index', ['class_id' => $class->id])->with('success', $msg);
    }

    public function cancel(Request $request, ClassSession $session)
    {
        $this->authorizeSession($request, $session);
        $session->update(['statut' => $session->isCancelled() ? ClassSession::PREVUE : ClassSession::ANNULEE]);
        return back()->with('success', $session->isCancelled() ? 'تلغات الحصة.' : 'رجعات الحصة.');
    }

    public function destroy(Request $request, ClassSession $session)
    {
        $this->authorizeSession($request, $session);
        if ($session->attendances()->exists()) {
            return back()->withErrors(['session' => 'ما يمكنش تمسح حصة تسجل فيها الغياب. تقدر تلغيها.']);
        }
        $session->delete();
        return back()->with('success', 'تمسحات الحصة.');
    }

    public function attendance(Request $request, ClassSession $session)
    {
        $this->authorizeSession($request, $session);
        $session->load(['schoolClass', 'subject', 'teacher']);
        $students = $this->students($session);
        $existing = Attendance::where('class_session_id', $session->id)->get()->keyBy('student_id');
        $waSent = WhatsApp::lastAbsence($existing->where('status', 'absent')->pluck('id'));
        $over = $session->isOver();
        return view('sessions.attendance', compact('session', 'students', 'existing', 'waSent', 'over'));
    }

    public function saveAttendance(Request $request, ClassSession $session)
    {
        $this->authorizeSession($request, $session);
        $request->validate(['records' => 'required|array']);
        if ($session->isCancelled()) {
            return back()->withErrors(['session' => 'هاد الحصة ملغاة.']);
        }
        $allowed = $this->students($session)->keyBy('id');
        $blocked = 0;
        foreach ($request->input('records') as $studentId => $row) {
            $student = $allowed->get((int) $studentId);
            if (! $student) continue;
            $status = in_array($row['status'] ?? '', ['present', 'absent', 'retard'], true) ? $row['status'] : 'present';
            if ($student->statut === SessionBilling::SUSPENDED && $status !== 'absent') {
                $blocked++;
                continue;
            }
            Attendance::updateOrCreate(
                ['student_id' => $student->id, 'date' => $session->date->toDateString(), 'subject_id' => $session->subject_id],
                [
                    'class_id' => $session->class_id,
                    'class_session_id' => $session->id,
                    'status' => $status,
                    'justifie' => ! empty($row['justifie']),
                    'motif' => $row['motif'] ?? null,
                ]
            );
            SessionBilling::checkAfterAttendance($student->fresh());
        }
        $session->update(['attendance_taken_at' => now(), 'attendance_by' => $request->user()->id]);
        $msg = 'تسجل الغياب ديال الحصة '.$session->label().'.';
        if ($blocked) $msg .= ' '.$blocked.' تلميذ موقوف مؤقتاً (خاصو يخلّص) ما تسجّلش حاضر.';
        return redirect()->route('sessions.attendance', $session)->with('success', $msg);
    }

    /** The bell page: everything waiting for this user. */
    public function reminders(Request $request)
    {
        $reminders = SessionReminders::for($request->user());
        return view('sessions.reminders', compact('reminders'));
    }

    private function students(ClassSession $session)
    {
        return Student::with('parents')
            ->where(fn ($w) => $w->where('class_id', $session->class_id)
                ->orWhereHas('schoolClasses', fn ($q) => $q->where('classes.id', $session->class_id)))
            ->whereIn('statut', ['Actif', SessionBilling::SUSPENDED])
            ->orderBy('nom')->orderBy('prenom')->get();
    }

    private function authorizeSession(Request $request, ClassSession $session): void
    {
        abort_unless(ClassSession::visibleTo($request->user())->whereKey($session->id)->exists(), 403);
    }

    private function weekStart(?string $date): Carbon
    {
        try {
            $d = $date ? Carbon::parse($date, ClassSession::TZ) : ClassSession::localNow();
        } catch (\Throwable) {
            $d = ClassSession::localNow();
        }
        return TimetableSnapshot::weekStart($d);
    }
}
