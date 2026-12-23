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
        $view = $request->get('vue', 'classe');
        if (! in_array($view, ['classe', 'enseignant', 'salle'], true)) $view = 'classe';
        $classId = $request->get('class_id');
        $teacherId = $request->get('teacher_id');
        $classes = SchoolClass::orderBy('nom')->get();
        $teachers = Teacher::where('statut','Actif')->orderBy('nom')->get();
        $subjects = Subject::orderBy('nom')->get();
        $jours = self::JOURS;

        $slotsQ = TimetableSlot::with(['schoolClass','subject','teacher']);
        if ($view === 'salle') {
            // every slot of the week, grouped by room
        } elseif ($view === 'enseignant' && $teacherId) {
            $slotsQ->where('teacher_id', $teacherId);
        } elseif ($view === 'enseignant') {
            $slotsQ->whereRaw('1 = 0');
        } elseif ($classId) {
            $slotsQ->where('class_id', $classId);
        } elseif ($classes->first()) {
            $classId = $classes->first()->id;
            $slotsQ->where('class_id', $classId);
        }
        $slots = $slotsQ->orderBy('debut')->get();

        // rooms: the rooms table plus every room name already typed on a slot
        $rooms = $this->roomNames();
        // room view columns: the rooms actually used in the timetable (all known rooms while it is still empty)
        $used = $slots->pluck('salle')->map(fn ($r) => trim((string) $r))->filter()->unique()->sort(SORT_NATURAL)->values();
        $roomCols = $used->isNotEmpty() ? $used : $rooms;
        if ($view === 'salle' && $slots->contains(fn ($s) => trim((string) $s->salle) === '')) $roomCols->push('');

        // Sunday only shows when something happens on Sunday (or in the room view, which shows the whole week)
        if ($view !== 'salle' && ! $slots->contains('jour', 'Dimanche')) $jours = array_slice($jours, 0, 6);

        return view('timetable.index', compact('slots','classes','teachers','subjects','jours','view','classId','teacherId','rooms','roomCols'));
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

    private function roomNames()
    {
        $fromTable = Room::where('actif', true)->orderBy('nom')->pluck('nom');
        $typed = TimetableSlot::whereNotNull('salle')->where('salle', '!=', '')->distinct()->orderBy('salle')->pluck('salle');
        return $fromTable->merge($typed)->map(fn ($r) => trim((string) $r))->filter()->unique()->sort(SORT_NATURAL)->values();
    }
}
