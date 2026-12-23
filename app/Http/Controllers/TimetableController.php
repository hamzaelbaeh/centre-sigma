<?php
namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableSlot;
use App\Services\TimetableSnapshot;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TimetableController extends Controller
{
    public const JOURS = ['Lundi','Mardi','Mercredi','Jeudi','Vendredi','Samedi','Dimanche'];

    public function index(Request $request)
    {
        // layout: by room (default) or by hour; filters are all optional and combine
        $view = $request->get('vue', 'salle');
        if (! in_array($view, ['salle', 'heure'], true)) $view = 'salle';
        $classId = $request->integer('class_id') ?: null;
        $teacherId = $request->integer('teacher_id') ?: null;
        $salle = trim((string) $request->get('salle', '')) ?: null;
        $date = is_string($request->get('date')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->get('date')) ? $request->get('date') : null;

        $classes = SchoolClass::with(['classLevels', 'subjects'])->orderBy('nom')->get();
        $classCat = $classes->mapWithKeys(fn ($c) => [$c->id => self::category($c)])->all();
        $teachers = Teacher::where('statut','Actif')->orderBy('nom')->get();
        $subjects = Subject::orderBy('nom')->get();
        $jours = self::JOURS;

        // a date shows the real sessions of that week (الحصص), otherwise the weekly timetable
        $week = null;
        $weekDates = [];
        if ($date) {
            $week = TimetableSnapshot::weekStart(\Carbon\Carbon::parse($date));
            foreach ($jours as $i => $j) $weekDates[$j] = $week->copy()->addDays($i);
            $slots = \App\Models\ClassSession::with(['schoolClass.subjects', 'subject', 'teacher'])
                ->whereBetween('date', [$week->toDateString(), $week->copy()->addDays(6)->toDateString()])
                ->when($classId, fn ($q) => $q->where('class_id', $classId))
                ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
                ->orderBy('date')->orderBy('debut')->get()
                ->each(fn ($s) => $s->setAttribute('jour', $jours[$s->date->dayOfWeekIso - 1]));
        } else {
            $slots = TimetableSlot::with(['schoolClass.subjects','subject','teacher'])
                ->when($classId, fn ($q) => $q->where('class_id', $classId))
                ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
                ->orderBy('debut')->get();
        }
        if ($salle !== null) $slots = $slots->filter(fn ($s) => trim((string) $s->salle) === $salle)->values();

        $rooms = $this->roomNames();
        $used = $slots->pluck('salle')->map(fn ($r) => trim((string) $r))->filter()->unique()->sort(SORT_NATURAL)->values();
        $roomCols = $salle !== null ? collect([$salle]) : ($used->isNotEmpty() ? $used : $rooms);
        if ($salle === null && $slots->contains(fn ($s) => trim((string) $s->salle) === '')) $roomCols->push('');

        $filtered = $classId || $teacherId || $salle;

        return view('timetable.index', compact('slots','classCat','classes','teachers','subjects','jours','view','classId','teacherId','salle','date','week','weekDates','rooms','roomCols','filtered'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'class_id' => 'required|exists:classes,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'jour' => ['required', Rule::in(self::JOURS)],
            'debut' => 'required|date_format:H:i',
            'fin' => 'required|date_format:H:i|after:debut',
            'salle' => 'nullable|string|max:100',
        ]);
        $data['salle'] = isset($data['salle']) ? trim($data['salle']) : null;
        $data['debut'] .= ':00';
        $data['fin'] .= ':00';

        if ($data['salle'] !== null && $data['salle'] !== '') {
            $clash = TimetableSlot::with('schoolClass')
                ->where('jour', $data['jour'])->where('salle', $data['salle'])
                ->where('debut', '<', $data['fin'])->where('fin', '>', $data['debut'])
                ->first();
            if ($clash) {
                return back()->withInput()->withErrors(['salle' => __('Cette salle est déjà occupée à cette heure : :classe (:debut-:fin).', [
                    'classe' => $clash->schoolClass?->nom ?? '—',
                    'debut' => substr((string) $clash->debut, 0, 5),
                    'fin' => substr((string) $clash->fin, 0, 5),
                ])]);
            }
        }

        TimetableSnapshot::beforeChange();
        TimetableSlot::create($data);
        TimetableSnapshot::afterChange();
        return back()->with('success', __('Créneau ajouté.'));
    }

    public function destroy(TimetableSlot $timetable)
    {
        TimetableSnapshot::beforeChange();
        $timetable->delete();
        TimetableSnapshot::afterChange();
        return back()->with('success', __('Créneau supprimé.'));
    }

    /** Colour groups shown in the legend, in display order: key => label. */
    public const CATEGORIES = [
        'bac2' => 'الثانية باك', 'bac1' => 'الأولى باك', 'college' => 'الإعدادي',
        'suivi' => 'التتبع (ابتدائي)', 'francais' => 'الفرنسية (ابتدائي)', 'primaire' => 'الابتدائي', 'quran' => 'القرآن الكريم', 'autre' => 'أخرى',
    ];

    /** Colour group of a class, from its levels and its subject. */
    public static function category(SchoolClass $c): string
    {
        $subject = mb_strtolower((string) ($c->subject?->nom ?? ''));
        $name = mb_strtolower((string) $c->nom);
        $has = fn (string ...$words) => (bool) array_filter($words, fn ($w) => str_contains($subject, $w) || str_contains($name, $w));
        $levels = $c->levelList();
        $any = fn (string $needle) => (bool) array_filter($levels, fn ($l) => str_contains($l, $needle));

        if ($has('قرآن', 'قران', 'coran')) return 'quran';
        if ($any('2ème bac')) return 'bac2';
        if ($any('1ère bac')) return 'bac1';
        if ($any('collège') || $any('Tronc')) return 'college';
        if ($any('primaire') || $any('Maternelle')) {
            if ($has('تتبع', 'suivi')) return 'suivi';
            if ($has('فرنس', 'franç', 'franc')) return 'francais';
            return 'primaire';
        }
        // no levels recorded: fall back on the class name
        if ($has('2 bac', '2bac', 'الثانية بكالوريا', '2 بكالوريا', 'الثانية باك')) return 'bac2';
        if ($has('1 bac', '1bac', 'أولى باك', 'الأولى باك', '1 بكالوريا')) return 'bac1';
        if ($has('إعدادي', 'اعدادي', 'collège')) return 'college';
        if ($has('تتبع', 'suivi')) return 'suivi';
        if ($has('ابتدائي', 'primaire')) return $has('فرنس', 'franç') ? 'francais' : 'primaire';
        return 'autre';
    }

    private function roomNames()
    {
        $fromTable = Room::where('actif', true)->orderBy('nom')->pluck('nom');
        $typed = TimetableSlot::whereNotNull('salle')->where('salle', '!=', '')->distinct()->orderBy('salle')->pluck('salle');
        return $fromTable->merge($typed)->map(fn ($r) => trim((string) $r))->filter()->unique()->sort(SORT_NATURAL)->values();
    }
}
