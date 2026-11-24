<?php
namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\PeriodBilling;
use Illuminate\Http\Request;

class ClassController extends Controller
{
    public function index()
    {
        $classes = SchoolClass::with(['teacher','students','room'])->withCount(['students as occupancy' => function($q){
            $q->where('students.statut','Actif');
        }])->orderBy('nom')->get();
        return view('classes.index', compact('classes'));
    }

    public function create()
    {
        $teachers = Teacher::where('statut','Actif')->orderBy('nom')->get();
        $rooms = Room::active()->get();
        return view('classes.create', compact('teachers','rooms'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => 'required|string',
            'niveau' => 'nullable|string',
            'room_id' => 'nullable|exists:rooms,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'capacite' => 'nullable|integer|min:1',
            'date_debut' => 'nullable|date',
        ]);
        $data['school_year_id'] = SchoolYear::active()?->id;
        $data['salle'] = null;
        if (!empty($data['room_id'])) {
            $room = Room::find($data['room_id']);
            $data['salle'] = $room?->nom;
        }
        $class = SchoolClass::create($data);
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
        $class->load('students.subjects');
        $assignableStudents = Student::with(['schoolClass','schoolClasses','subjects'])->orderBy('nom')->orderBy('prenom')->get();

        $niveauOrder = array_flip(Student::NIVEAUX_SCOLAIRES);
        $niveaux = $assignableStudents
            ->pluck('niveau_scolaire')
            ->filter()
            ->unique()
            ->sortBy(fn ($n) => $niveauOrder[$n] ?? 999)
            ->values();
        $subjects = $assignableStudents
            ->flatMap(fn ($s) => $s->subjects)
            ->unique('id')
            ->sortBy('nom')
            ->values();

        return view('classes.edit', compact('class','teachers','rooms','assignableStudents','niveaux','subjects'));
    }

    public function update(Request $request, SchoolClass $class)
    {
        $data = $request->validate([
            'nom' => 'required|string',
            'niveau' => 'nullable|string',
            'room_id' => 'nullable|exists:rooms,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'capacite' => 'nullable|integer|min:1',
            'date_debut' => 'nullable|date',
        ]);
        if (!empty($data['room_id'])) {
            $room = Room::find($data['room_id']);
            $data['salle'] = $room?->nom;
        } else {
            $data['room_id'] = null;
            $data['salle'] = null;
        }
        $class->update($data);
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
        $class->students()->sync($ids);
        $affected = array_values(array_unique(array_merge($previous, $ids)));
        if ($affected) {
            foreach (Student::whereIn('id', $affected)->get() as $st) {
                $st->refreshPrimaryClassId();
            }
        }

        return back()->with('success', __('Affectation des élèves mise à jour.'));
    }
}
