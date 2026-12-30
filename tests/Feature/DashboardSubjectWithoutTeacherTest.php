<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardSubjectWithoutTeacherTest extends TestCase
{
    use RefreshDatabase;

    /** The teacher is known from the timetable only, not linked to the subject: the home page used to crash. */
    public function test_home_opens_when_a_scheduled_subject_has_no_linked_teacher(): void
    {
        Carbon::setTestNow('2026-12-30 11:00:00');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $phy = Subject::create(['nom' => 'الفيزياء', 'code' => 'PHY', 'prix' => 150]);
        $t = Teacher::create(['matricule' => 'ENS1', 'nom' => 'أستاذ', 'prenom' => 'الفيزياء', 'statut' => 'Actif']);
        $c = SchoolClass::create(['nom' => 'فيزياء', 'niveau' => 'Lycée', 'capacite' => 30]);
        TimetableSlot::create(['class_id' => $c->id, 'subject_id' => $phy->id, 'teacher_id' => $t->id, 'jour' => 'Mardi', 'debut' => '18:30', 'fin' => '20:00']);
        $s = Student::create(['nom' => 'S', 'prenom' => 'P', 'statut' => 'Actif', 'niveau_scolaire' => '2ème bac', 'date_inscription' => '2026-12-01']);
        $s->subjects()->sync([$phy->id => ['prix' => 150]]);
        Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'periode' => '2026-12', 'montant' => 150, 'paye' => 0, 'statut' => 'Non payé',
            'details' => [['subject_id' => $phy->id, 'subject' => 'الفيزياء', 'amount' => 150]]]);

        $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee('<td>أستاذ الفيزياء</td>', false);
    }
}
