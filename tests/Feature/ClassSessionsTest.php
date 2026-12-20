<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\SessionReminders;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassSessionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 16/12/2026, 20:00 in Morocco.
        Carbon::setTestNow(Carbon::parse('2026-12-16 20:00', ClassSession::TZ));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
    }

    private function teacher(string $nom = 'عبد العالي'): Teacher
    {
        return Teacher::create(['nom' => $nom, 'prenom' => '', 'statut' => 'Actif']);
    }

    private function classWith(int $students = 2, ?Teacher $t = null, string $nom = 'فيزياء 1 باك'): SchoolClass
    {
        $c = SchoolClass::create(['nom' => $nom, 'teacher_id' => $t?->id, 'date_debut' => '2026-12-01']);
        for ($i = 1; $i <= $students; $i++) {
            $s = Student::create(['nom' => $nom.' '.$i, 'prenom' => 'X', 'statut' => 'Actif', 'date_inscription' => '2026-11-01']);
            $c->students()->attach($s->id);
        }
        return $c;
    }

    public function test_running_class_without_planned_session_raises_a_plan_reminder(): void
    {
        $u = $this->admin();
        $c = $this->classWith();
        SchoolClass::create(['nom' => 'لم يبدأ', 'date_debut' => '2027-09-01'])->students()->attach(Student::first()->id);

        $r = SessionReminders::for($u);
        $this->assertCount(1, $r);
        $this->assertSame('plan', $r[0]['type']);
        $this->assertStringContainsString($c->nom, $r[0]['text']);

        ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-18', 'debut' => '18:00', 'fin' => '19:00']);
        $this->assertCount(0, SessionReminders::for($u));
    }

    public function test_past_session_without_attendance_raises_reminder_until_attendance_is_saved(): void
    {
        $u = $this->admin();
        $c = $this->classWith(2);
        // Today 18:00-19:00 is over at 20:00; tomorrow's session keeps the planning reminder quiet.
        $past = ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-16', 'debut' => '18:00', 'fin' => '19:00']);
        ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-17', 'debut' => '18:00', 'fin' => '19:00']);
        $later = ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-16', 'debut' => '20:30', 'fin' => '21:30']);

        $r = SessionReminders::for($u);
        $this->assertCount(1, $r);
        $this->assertSame('attendance', $r[0]['type']);
        $this->assertSame(route('sessions.attendance', $past), $r[0]['url']);
        $this->assertFalse($later->needsAttendance());

        $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee(route('reminders.index'), false);
        $this->get(route('reminders.index'))->assertOk()->assertSee('خاصك تسجل الغياب');

        [$a, $b] = $c->students()->orderBy('students.id')->get()->all();
        $this->get(route('sessions.attendance', $past))->assertOk()->assertSee($a->full_name)->assertSee($b->full_name);
        $this->post(route('sessions.attendance.store', $past), ['records' => [
            $a->id => ['status' => 'present'],
            $b->id => ['status' => 'absent', 'motif' => 'مريض'],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertNotNull($past->fresh()->attendance_taken_at);
        $this->assertSame('absent', Attendance::where('student_id', $b->id)->value('status'));
        $this->assertSame($past->id, (int) Attendance::where('student_id', $b->id)->value('class_session_id'));
        $this->assertCount(0, SessionReminders::for($u));
    }

    public function test_entering_a_session_in_the_past_sends_straight_to_attendance(): void
    {
        $u = $this->admin();
        $c = $this->classWith(1);
        $res = $this->actingAs($u)->post(route('sessions.store'), [
            'class_id' => $c->id, 'date' => '2026-12-15', 'debut' => '17:00', 'fin' => '18:00',
        ]);
        $s = ClassSession::first();
        $res->assertRedirect(route('sessions.attendance', $s));
        $this->assertSame('attendance', SessionReminders::for($u)->first()['type']);

        // Same class, same day and hour: refused.
        $this->post(route('sessions.store'), ['class_id' => $c->id, 'date' => '2026-12-15', 'debut' => '17:00', 'fin' => '18:00'])
            ->assertSessionHasErrors('date');
        $this->assertSame(1, ClassSession::count());
    }

    public function test_future_session_is_planned_without_attendance_reminder(): void
    {
        $u = $this->admin();
        $c = $this->classWith(1);
        $this->actingAs($u)->post(route('sessions.store'), [
            'class_id' => $c->id, 'date' => '2026-12-19', 'debut' => '10:00', 'fin' => '11:00',
        ])->assertRedirect();
        $this->assertCount(0, SessionReminders::for($u));
        $this->get(route('sessions.index', ['semaine' => '2026-12-14']))->assertOk()->assertSee('مبرمجة');
    }

    public function test_week_sessions_are_created_from_the_weekly_timetable(): void
    {
        $u = $this->admin();
        $c = $this->classWith(1);
        TimetableSlot::create(['class_id' => $c->id, 'jour' => 'Mardi', 'debut' => '18:00', 'fin' => '19:00']);
        TimetableSlot::create(['class_id' => $c->id, 'jour' => 'Samedi', 'debut' => '10:00', 'fin' => '12:00']);

        $this->actingAs($u)->post(route('sessions.from_timetable'), ['semaine' => '2026-12-14'])->assertRedirect();
        $this->assertEqualsCanonicalizing(['2026-12-15', '2026-12-19'],
            ClassSession::pluck('date')->map(fn ($d) => $d->toDateString())->all());

        // Running it again does not duplicate.
        $this->post(route('sessions.from_timetable'), ['semaine' => '2026-12-14']);
        $this->assertSame(2, ClassSession::count());
    }

    public function test_teacher_account_only_sees_and_records_its_own_classes(): void
    {
        $this->admin();
        $mine = $this->teacher('عزيز');
        $other = $this->teacher('سلمى');
        $cMine = $this->classWith(1, $mine, 'رياضيات');
        $cOther = $this->classWith(1, $other, 'فرنسية');
        $sMine = ClassSession::create(['class_id' => $cMine->id, 'date' => '2026-12-16', 'debut' => '17:00', 'fin' => '18:00']);
        $sOther = ClassSession::create(['class_id' => $cOther->id, 'date' => '2026-12-16', 'debut' => '17:00', 'fin' => '18:00']);

        $t = User::create(['username' => 'aziz', 'name' => 'عزيز', 'password' => 'secret-pass', 'role' => 'Enseignant', 'teacher_id' => $mine->id, 'is_active' => true]);

        $texts = SessionReminders::for($t)->pluck('text')->implode(' | ');
        $this->assertStringContainsString('رياضيات', $texts);
        $this->assertStringNotContainsString('فرنسية', $texts);

        $this->actingAs($t)->get(route('dashboard'))->assertRedirect(route('sessions.index'));
        $this->get(route('students.index'))->assertForbidden();
        $this->get(route('payments.index'))->assertForbidden();
        $this->get(route('sessions.index'))->assertOk()->assertSee('رياضيات')->assertDontSee('فرنسية');
        $this->get(route('sessions.attendance', $sOther))->assertForbidden();

        $st = $cMine->students()->first();
        $this->get(route('sessions.attendance', $sMine))->assertOk()->assertSee($st->full_name);
        $this->post(route('sessions.attendance.store', $sMine), ['records' => [$st->id => ['status' => 'absent']]])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($sMine->fresh()->attendance_taken_at);

        // A student of another class cannot be slipped into this session's sheet.
        $intruder = $cOther->students()->first();
        $this->post(route('sessions.attendance.store', $sMine), ['records' => [$intruder->id => ['status' => 'absent']]]);
        $this->assertSame(0, Attendance::where('student_id', $intruder->id)->count());
    }

    public function test_secretary_records_attendance_too(): void
    {
        $this->admin();
        $c = $this->classWith(1);
        $s = ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-16', 'debut' => '17:00', 'fin' => '18:00']);
        $sec = User::create(['username' => 'hanane', 'name' => 'حنان', 'password' => 'secret-pass', 'role' => 'Secrétaire', 'is_active' => true]);
        $st = $c->students()->first();
        $this->actingAs($sec)->post(route('sessions.attendance.store', $s), ['records' => [$st->id => ['status' => 'present']]])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($s->fresh()->attendance_taken_at);
    }

    public function test_cancelled_session_needs_no_attendance(): void
    {
        $u = $this->admin();
        $c = $this->classWith(1);
        $s = ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-16', 'debut' => '17:00', 'fin' => '18:00']);
        ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-18', 'debut' => '17:00', 'fin' => '18:00']);
        $this->actingAs($u)->post(route('sessions.cancel', $s))->assertRedirect();
        $this->assertTrue($s->fresh()->isCancelled());
        $this->assertCount(0, SessionReminders::for($u));
    }

    public function test_recurring_sessions_from_class_start_with_past_ones_counted_as_recorded(): void
    {
        $u = $this->admin();
        $c = $this->classWith(1); // starts 2026-12-01
        $this->actingAs($u)->post(route('sessions.recurring'), [
            'class_id' => $c->id, 'jours' => [6, 7], 'debut' => '18:30', 'fin' => '20:00',
            'du' => '2026-11-01', 'au' => '2026-12-20', 'passees_faites' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        // Saturdays and Sundays from 1/12 (class start) to 20/12: 5,6,12,13,19,20.
        $dates = ClassSession::orderBy('date')->pluck('date')->map(fn ($d) => $d->toDateString())->all();
        $this->assertSame(['2026-12-05', '2026-12-06', '2026-12-12', '2026-12-13', '2026-12-19', '2026-12-20'], $dates);
        $this->assertSame(4, ClassSession::whereNotNull('attendance_taken_at')->count()); // over before Wed 16/12 20:00
        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, SessionReminders::attendance($u)->count());

        // Again: nothing duplicated.
        $this->post(route('sessions.recurring'), [
            'class_id' => $c->id, 'jours' => [6, 7], 'debut' => '18:30', 'fin' => '20:00', 'du' => '2026-12-01', 'au' => '2026-12-20',
        ]);
        $this->assertSame(6, ClassSession::count());
    }

    public function test_unpaid_student_present_twice_gets_an_alert_not_a_suspension(): void
    {
        $u = $this->admin();
        $c = $this->classWith(1);
        $st = $c->students()->first();
        \App\Models\Payment::create(['student_id' => $st->id, 'type' => 'Mensualité', 'montant' => 150, 'paye' => 0, 'periode' => '2026-12', 'statut' => 'Non payé']);
        foreach (['2026-12-14', '2026-12-15'] as $d) {
            $s = ClassSession::create(['class_id' => $c->id, 'date' => $d, 'debut' => '17:00', 'fin' => '18:00']);
            $this->actingAs($u)->post(route('sessions.attendance.store', $s), ['records' => [$st->id => ['status' => 'present']]]);
        }
        $this->assertSame('Actif', $st->fresh()->statut);
        $this->assertSame(1, \App\Models\StudentAlert::where('student_id', $st->id)->count());
    }
}
