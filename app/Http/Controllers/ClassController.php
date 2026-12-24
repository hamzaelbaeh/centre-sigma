<?php
namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\ClassNiveaux;
use App\Services\PeriodBilling;
use Illuminate\Http\Request;

class ClassController extends Controller
{
    public function index()
    {
        $classes = SchoolClass::with(['teacher','students','room','subjects'])->withCount(['students as occupancy' => function($q){
            $q->where('students.statut','Actif');
        }])->orderBy('nom')->get();
        return view('classes.index', compact('classes'));
    }

    public function create()
    {
        $teachers = Teacher::where('statut','Actif')->orderBy('nom')->get();
        $rooms = Room::active()->get();
        $selectedNiveaux = old('niveaux', []);
        $subjectsList = \App\Models\Subject::orderBy('nom')->get();
        return view('classes.create', compact('teachers','rooms','selectedNiveaux','subjectsList'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => 'required|string',
            'niveau' => 'nullable|string',
            'niveaux' => 'nullable|array',
            'niveaux.*' => 'nullable|string|in:'.implode(',', Student::NIVEAUX_SCOLAIRES),
            'room_id' => 'nullable|exists:rooms,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'capacite' => 'nullable|integer|min:1',
            'date_debut' => 'nullable|date',
            'subject_id' => 'required|exists:subjects,id',
        ]);
        $data['school_year_id'] = SchoolYear::active()?->id;
        $data['salle'] = null;
        if (!empty($data['room_id'])) {
            $room = Room::find($data['room_id']);
            $data['salle'] = $room?->nom;
        }
        $niveaux = ClassNiveaux::ordered($request->input('niveaux', []));
        unset($data['niveaux']);
        $data['niveau'] = $niveaux ? ClassNiveaux::summarize($niveaux) : ($data['niveau'] ?? null);
        $subjectId = $data['subject_id'] ?? null;
        unset($data['subject_id']);
        $class = SchoolClass::create($data);
        $class->syncLevels($niveaux);
        $class->setSubject($subjectId);
        $n = PeriodBilling::generateForClass($class);
        return redirect()->route('classes.index')->with('success', __('Classe créée.').($n ? ' '.__(':n mensualité(s) générée(s).', ['n' => $n]) : ''));
    }

    public function show(Request $request, SchoolClass $class)
    {
        $class->load(['teacher','students.subjects','subjects','timetableSlots.subject','room']);

        $niveauOrder = array_flip(Student::NIVEAUX_SCOLAIRES);
        $niveaux = $class->students
            ->pluck('niveau_scolaire')
            ->filter()
            ->unique()
            ->sortBy(fn ($n) => $niveauOrder[$n] ?? 999)
            ->values();

        $subjects = $class->students
            ->flatMap(fn ($s) => $s->subjects)
            ->unique('id')
            ->sortBy('nom')
            ->values();

        $filterNiveau = trim((string) $request->query('niveau', ''));
        if ($filterNiveau === 'all') {
            $filterNiveau = '';
        }
        $matiere = trim((string) $request->query('matiere', ''));
        $filterSubjectId = ($matiere !== '' && $matiere !== 'all') ? (int) $matiere : 0;

        $students = $class->students;
        if ($filterNiveau !== '') {
            $students = $students->where('niveau_scolaire', $filterNiveau);
        }
        if ($filterSubjectId > 0) {
            $students = $students->filter(fn ($s) => $s->subjects->contains('id', $filterSubjectId));
        }
        $students = $students->values();
        $filteredCount = $students->count();
        $totalCount = $class->students->count();

        $assignableStudents = Student::with(['schoolClass','schoolClasses','subjects'])->orderBy('nom')->orderBy('prenom')->get();
        return view('classes.show', compact(
            'class', 'assignableStudents', 'students', 'niveaux', 'subjects',
            'filterNiveau', 'filterSubjectId', 'filteredCount', 'totalCount'
        ));
    }

    public function edit(SchoolClass $class)
    {
        $teachers = Teacher::where('statut','Actif')->orderBy('nom')->get();
        $rooms = Room::active()->get();
        $class->load(['students.schoolClasses','students.subjects','classLevels']);
        $members = $class->students->sortBy(fn ($s) => [$s->nom, $s->prenom])->values();
        $memberIds = $members->pluck('id')->all();
        $addableStudents = Student::with(['schoolClasses','subjects'])
            ->whereNotIn('id', $memberIds ?: [0])
            ->orderByRaw("CASE WHEN statut = 'Actif' THEN 0 ELSE 1 END")
            ->orderBy('nom')->orderBy('prenom')
            ->get();
        $selectedNiveaux = old('niveaux', $class->levelList());

        $subjectsList = \App\Models\Subject::orderBy('nom')->get();
        return view('classes.edit', compact('class','teachers','rooms','members','addableStudents','selectedNiveaux','subjectsList'));
    }

    public function update(Request $request, SchoolClass $class)
    {
        $data = $request->validate([
            'nom' => 'required|string',
            'niveau' => 'nullable|string',
            'niveaux' => 'nullable|array',
            'niveaux.*' => 'nullable|string|in:'.implode(',', Student::NIVEAUX_SCOLAIRES),
            'room_id' => 'nullable|exists:rooms,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'capacite' => 'nullable|integer|min:1',
            'date_debut' => 'nullable|date',
            'subject_id' => 'required|exists:subjects,id',
        ]);
        if (!empty($data['room_id'])) {
            $room = Room::find($data['room_id']);
            $data['salle'] = $room?->nom;
        } else {
            $data['room_id'] = null;
            $data['salle'] = null;
        }
        $niveaux = ClassNiveaux::ordered($request->input('niveaux', []));
        unset($data['niveaux']);
        $currentLevels = $class->levelList();
        if ($niveaux !== $currentLevels) {
            $data['niveau'] = ClassNiveaux::summarize($niveaux);
        } else {
            unset($data['niveau']);
        }
        $subjectId = $data['subject_id'] ?? null;
        unset($data['subject_id']);
        $class->update($data);
        $class->syncLevels($niveaux);
        $class->setSubject($subjectId); // only future invoices follow this; existing invoices never change
        // class started (date_debut set/changed and reached): create its students' missing invoices from the start month
        $n = $class->wasChanged('date_debut') ? PeriodBilling::generateForClass($class->fresh()) : 0;
        return redirect()->route('classes.index')->with('success', __('Classe mise à jour.').($n ? ' '.__(':n mensualité(s) générée(s).', ['n' => $n]) : ''));
    }

    public function destroy(SchoolClass $class)
    {
        $class->delete();
        return redirect()->route('classes.index')->with('success', __('Classe supprimée.'));
    }

    /**
     * Sync membership for THIS class only. Students stay in their other classes.
     * students.class_id is kept as the first (lowest id) attached class.
     */
    public function syncStudents(Request $request, SchoolClass $class)
    {
        $data = $request->validate([
            'students' => 'nullable|array',
            'students.*' => 'exists:students,id',
        ]);
        $ids = array_values(array_unique(array_map('intval', $data['students'] ?? [])));
        $previous = $class->students()->pluck('students.id')->all();
        $prevSorted = $previous;
        $newSorted = $ids;
        sort($prevSorted);
        sort($newSorted);
        if ($prevSorted === $newSorted) {
            return back()->with('success', __('Affectation des élèves mise à jour.'));
        }
        $class->students()->sync($ids);
        $affected = array_values(array_unique(array_merge($previous, $ids)));
        if ($affected) {
            foreach (Student::whereIn('id', $affected)->get() as $st) {
                $st->refreshPrimaryClassId();
            }
        }
        // A student added here also gets the class's subjects and this month's invoice (it used to stay unbilled).
        $added = array_values(array_diff($ids, $previous));
        $billed = 0;
        foreach (Student::whereIn('id', $added)->get() as $st) {
            if ($this->enrollInClassSubjects($st, $class)) $billed++;
        }

        return back()->with('success', __('Affectation des élèves mise à jour.')
            .($billed ? ' '.trans_choice(':n élève facturé pour ce mois.|:n élèves facturés pour ce mois.', $billed, ['n' => $billed]) : ''));
    }

    /**
     * Attach the class's subjects the student does not have yet, at the rule price (PricingRules), then re-bill
     * the current month. A subject still at the "one subject" price drops to the "several subjects" price.
     */
    private function enrollInClassSubjects(Student $student, SchoolClass $class): bool
    {
        $student->loadMissing('subjects', 'parents');
        $have = $student->subjects->pluck('id')->map(fn ($id) => (int) $id)->all();
        $new = $class->subjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->diff($have)->values();
        if ($new->isNotEmpty()) {
            $count = count($have) + $new->count();
            $hasSibling = \App\Services\PricingRules::siblingsOf($student->parents->pluck('id')->all(), $student->id)->isNotEmpty();
            $rule = \App\Services\PricingRules::price($student->niveau_scolaire, $count, $hasSibling);
            $attach = [];
            foreach ($new as $sid) {
                $attach[$sid] = ['prix' => $rule ?? (float) \App\Models\Subject::whereKey($sid)->value('prix')];
            }
            $student->subjects()->attach($attach);
            $group = \App\Services\PricingRules::group($student->niveau_scolaire);
            if ($rule !== null && $group) {
                $single = \App\Services\PricingRules::RULES[$group]['single'];
                foreach ($student->subjects as $sub) {
                    if (abs((float) $sub->pivot->prix - $single) < 0.005 && abs($rule - $single) > 0.005) {
                        $student->subjects()->updateExistingPivot($sub->id, ['prix' => $rule]);
                    }
                }
            }
        }
        if ($student->statut !== 'Actif') return false;
        $r = \App\Services\PeriodBilling::rebillMonth($student->fresh(), now()->format('Y-m'));
        return (bool) $r['changed'];
    }
}
