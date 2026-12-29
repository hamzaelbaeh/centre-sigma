<?php
namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\MonthlyReport;
use App\Services\PricingRules;
use App\Services\StudentMonths;
use Illuminate\Http\Request;

/** «حساب الشهور»: one card per month of a student, corrected by hand when needed (App\Services\StudentMonths). */
class StudentMonthController extends Controller
{
    /** Old address of the page: the cards are now inside the student's card. */
    public function index(Student $student)
    {
        return redirect(route('students.show', $student).'#months');
    }

    /** What the month cards need (students.partials.months). */
    public static function viewData(Student $student): array
    {
        $student->loadMissing(['subjects', 'parents', 'schoolClasses']);
        $cards = array_reverse(StudentMonths::cards($student), true);
        // classes that can be added, the student's level first
        $classes = SchoolClass::with(['subjects', 'classLevels'])->orderBy('nom')->get()->filter(fn ($c) => $c->subjects->isNotEmpty())
            ->sortBy(fn ($c) => in_array($student->niveau_scolaire, $c->levelList(), true) ? 0 : 1)->values();
        $sibling = PricingRules::siblingsOf($student->parents->pluck('id')->all(), $student->id)->isNotEmpty();
        $rulePrice = PricingRules::price($student->niveau_scolaire, $student->subjects->count() + 1, $sibling);
        return compact('cards', 'classes', 'rulePrice');
    }

    private function lines(Request $request): array
    {
        return $request->validate([
            'lines' => 'present|array|max:20',
            'lines.*.subject_id' => 'nullable|integer',
            'lines.*.class_id' => 'nullable|integer',
            'lines.*.start_on' => 'nullable|date_format:Y-m-d',
            'lines.*.stop_on' => 'nullable|date_format:Y-m-d',
            'lines.*.prix' => 'required|numeric|min:0|max:100000',
            'lines.*.skip' => 'nullable|boolean',
        ], ['lines.*.prix.*' => 'الثمن خاصو يكون رقم.', 'lines.*.*.date_format' => 'التاريخ ماشي صحيح.'])['lines'];
    }

    /** AJAX: what the correction gives, nothing saved. */
    public function preview(Request $request, Student $student, string $periode)
    {
        return response()->json(StudentMonths::preview($student, $periode, $this->lines($request)));
    }

    /** AJAX: save the correction; the page is reloaded by the script. */
    public function store(Request $request, Student $student, string $periode)
    {
        $changed = StudentMonths::save($student, $periode, $this->lines($request), $request->user()?->id);
        $month = MonthlyReport::monthLabel($periode);
        session()->flash('success', $changed ? "تعاود الحساب ديال $month. التعديل ديالك هو المعتمد." : 'ما تبدل والو، الحساب هو هذاك.');
        return response()->json(['ok' => true, 'changed' => $changed]);
    }

    public function reset(Request $request, Student $student, string $periode)
    {
        StudentMonths::reset($student, $periode, $request->user()?->id);
        // the same cards are on the student's card and on the student's payments page
        $page = route('payments.student', $student);
        return redirect((url()->previous() === $page ? $page : route('students.show', $student)).'#m-'.$periode)->with('success', 'رجع '.MonthlyReport::monthLabel($periode).' كيفما كان قبل التعديل.');
    }
}
