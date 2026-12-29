<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentMonthEdit;
use App\Models\Subject;
use App\Models\User;
use App\Services\PeriodBilling;
use App\Services\SessionBilling;
use App\Services\StudentMonths;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Month cards: automatic invoices as before, and a month corrected by hand keeps the correction. */
class StudentMonthsTest extends TestCase
{
    use RefreshDatabase;

    private Subject $math;
    private Subject $phys;
    private SchoolClass $mathClass;
    private SchoolClass $physClass;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29');
        $this->math = Subject::create(['nom' => 'Maths', 'prix' => 150]);
        $this->phys = Subject::create(['nom' => 'Physique', 'prix' => 150]);
        $this->mathClass = SchoolClass::create(['nom' => 'M', 'date_debut' => '2026-10-01']); $this->mathClass->setSubject($this->math->id);
        $this->physClass = SchoolClass::create(['nom' => 'P', 'date_debut' => '2026-10-01']); $this->physClass->setSubject($this->phys->id);
        $this->actingAs(User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]));
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function student(array $invoiced = ['2026-10', '2026-11', '2026-12']): Student
    {
        $s = Student::create(['nom' => 'N', 'prenom' => 'P', 'statut' => 'Actif', 'date_inscription' => '2026-10-01']);
        $s->schoolClasses()->sync([$this->mathClass->id]); $s->refreshPrimaryClassId();
        $s->subjects()->sync([$this->math->id => ['prix' => 150]]);
        foreach ($invoiced as $p) PeriodBilling::createInvoice($s->fresh(), $p);
        return $s->fresh();
    }

    private function mathLine(array $o = []): array { return $o + ['subject_id' => $this->math->id, 'start_on' => '2026-10-01', 'stop_on' => null, 'prix' => 150, 'skip' => false]; }
    private function physLine(array $o = []): array { return $o + ['class_id' => $this->physClass->id, 'start_on' => '2026-12-16', 'stop_on' => null, 'prix' => 120, 'skip' => false]; }

    private function save(Student $s, string $p, array $lines)
    {
        return $this->postJson(route('students.months.store', [$s, $p]), ['lines' => $lines]);
    }

    private function due(Student $s, string $p): ?float
    {
        $all = Payment::where('student_id', $s->id)->where('type', 'Mensualité')->where('periode', $p)->where('statut', '!=', 'Annulé')->get();
        $this->assertLessThanOrEqual(1, $all->count(), 'one active invoice per month');
        return $all->first() ? (float) $all->first()->montant : null;
    }

    public function test_without_correction_nothing_changes(): void
    {
        $s = $this->student();
        $before = Payment::orderBy('id')->get()->toArray();
        $this->assertEquals(PeriodBilling::automatic($s, '2026-12'), PeriodBilling::forStudent($s, '2026-12'));
        $this->get(route('students.months', $s))->assertOk()->assertSee('دجنبر 2026')->assertSee('أكتوبر 2026')->assertDontSee('معدل بيدك');
        $this->save($s, '2026-12', [$this->mathLine()])->assertOk()->assertJson(['changed' => false]);
        $this->assertSame(0, StudentMonthEdit::count());
        $this->assertEquals($before, Payment::orderBy('id')->get()->toArray());
        $this->assertSame(1, PeriodBilling::generateMonth('2027-01'));
        $this->assertSame(150.0, $this->due($s, '2027-01'));
    }

    public function test_start_date_correction_wins_over_the_automatic_invoice(): void
    {
        $s = $this->student();
        $this->save($s, '2026-12', [$this->mathLine(['start_on' => '2026-12-16'])])->assertOk();
        $this->assertSame(75.0, $this->due($s, '2026-12'));
        $this->assertSame(150.0, $this->due($s, '2026-11'));
        // every automatic path keeps it
        $this->assertFalse(PeriodBilling::rebillMonth($s->fresh(), '2026-12')['changed']);
        $this->post(route('students.rebill', $s));
        $this->assertSame(0, PeriodBilling::generateMonth('2026-12'));
        $this->put(route('students.update', $s), ['nom' => 'N', 'prenom' => 'P', 'statut' => 'Actif', 'date_inscription' => '2026-10-01',
            'class_ids' => [$this->mathClass->id], 'subjects' => [$this->math->id], 'subject_prix' => [$this->math->id => 200]])->assertSessionHasNoErrors();
        $this->assertSame(75.0, $this->due($s, '2026-12'));
        // the next month is automatic again
        PeriodBilling::generateMonth('2027-01');
        $this->assertSame(200.0, $this->due($s, '2027-01'));
        $this->get(route('students.months', $s))->assertSee('معدل بيدك');
    }

    public function test_correction_made_before_the_invoice_is_used_when_it_is_generated(): void
    {
        $s = $this->student(['2026-10', '2026-11']);
        $this->save($s, '2026-12', [$this->mathLine(['prix' => 100])])->assertOk();
        Payment::where('periode', '2026-12')->delete();
        PeriodBilling::generateMonth('2026-12');
        $this->assertSame(100.0, $this->due($s, '2026-12'));
    }

    public function test_end_date_stops_the_subject_for_the_later_months_and_keeps_the_money(): void
    {
        $s = $this->student();
        foreach (['2026-11', '2026-12'] as $p) {
            $inv = Payment::where('periode', $p)->first();
            PaymentTransaction::create(['payment_id' => $inv->id, 'date' => '2026-12-01', 'montant' => 150, 'mode' => 'Espèces']);
            $inv->update(['paye' => 150, 'statut' => 'Soldé']);
        }
        $lines = [$this->mathLine(['stop_on' => '2026-11-10'])];
        $this->postJson(route('students.months.preview', [$s, '2026-11']), ['lines' => $lines])->assertOk()
            ->assertJsonPath('months.0.after', 50)->assertJsonPath('months.1.periode', '2026-12')->assertJsonPath('months.1.after', 0)->assertJsonPath('ended', ['Maths']);
        $this->assertSame(0, StudentMonthEdit::count());
        $this->save($s, '2026-11', $lines)->assertOk();
        $this->assertSame([150.0, 50.0, null], [$this->due($s, '2026-10'), $this->due($s, '2026-11'), $this->due($s, '2026-12')]);
        $s = $s->fresh();
        $this->assertCount(0, $s->subjects); $this->assertCount(0, $s->schoolClasses); $this->assertNull($s->class_id);
        $this->assertSame(300.0, (float) PaymentTransaction::sum('montant'));
        $this->assertSame(250.0, SessionBilling::availableCredit($s));
        $this->assertSame(0, PeriodBilling::generateMonth('2027-01'));

        // back as it was: invoices, subject, class, and the months are automatic again
        $this->post(route('students.months.reset', [$s, '2026-11']))->assertSessionHasNoErrors();
        $this->assertSame([150.0, 150.0], [$this->due($s, '2026-11'), $this->due($s, '2026-12')]);
        $s = $s->fresh();
        $this->assertSame([$this->math->id], $s->subjects->pluck('id')->all()); $this->assertSame($this->mathClass->id, (int) $s->class_id);
        $this->assertSame(0, StudentMonthEdit::count());
        $this->assertSame(0.0, SessionBilling::availableCredit($s));
    }

    public function test_add_a_subject_and_it_continues(): void
    {
        $s = $this->student();
        $this->save($s, '2026-11', [$this->mathLine(), $this->physLine(['start_on' => '2026-11-16'])])->assertOk();
        $this->assertSame([210.0, 270.0], [$this->due($s, '2026-11'), $this->due($s, '2026-12')]);
        $s = $s->fresh();
        $this->assertEqualsCanonicalizing([$this->math->id, $this->phys->id], $s->subjects->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$this->mathClass->id, $this->physClass->id], $s->schoolClasses->pluck('id')->all());
        PeriodBilling::generateMonth('2027-01');
        $this->assertSame(270.0, $this->due($s, '2027-01'));
        // stopping it in December: next month (already invoiced) loses it, november stays
        $this->save($s, '2026-12', [['subject_id' => $this->phys->id, 'start_on' => '2026-11-16', 'stop_on' => '2026-12-15', 'prix' => 120]])->assertOk();
        $this->assertSame([210.0, 210.0, 150.0], [$this->due($s, '2026-11'), $this->due($s, '2026-12'), $this->due($s, '2027-01')]);
        $this->assertSame([$this->math->id], $s->fresh()->subjects->pluck('id')->all());
    }

    public function test_add_and_stop_in_a_past_month_does_not_enrol(): void
    {
        $s = $this->student();
        $this->save($s, '2026-11', [$this->mathLine(), $this->physLine(['start_on' => '2026-11-01', 'stop_on' => '2026-11-15'])])->assertOk();
        $this->assertSame([210.0, 150.0], [$this->due($s, '2026-11'), $this->due($s, '2026-12')]);
        $this->assertSame([$this->math->id], $s->fresh()->subjects->pluck('id')->all());
    }

    public function test_skip_is_for_one_month_only(): void
    {
        $s = $this->student();
        $this->save($s, '2026-11', [$this->mathLine(['skip' => true])])->assertOk();
        $this->assertSame([null, 150.0], [$this->due($s, '2026-11'), $this->due($s, '2026-12')]);
        $this->assertSame([$this->math->id], $s->fresh()->subjects->pluck('id')->all());
        PeriodBilling::generateMonth('2026-11');
        $this->assertNull($this->due($s, '2026-11'));
        $this->save($s, '2026-11', [$this->mathLine()])->assertOk();
        $this->assertSame(150.0, $this->due($s, '2026-11'));
    }

    public function test_subject_given_later_from_the_class_page_is_billed_on_a_corrected_month(): void
    {
        $s = $this->student();
        $this->save($s, '2026-12', [$this->mathLine(['prix' => 100])])->assertOk();
        $this->post(route('classes.students.sync', $this->physClass), ['students' => [$s->id]])->assertSessionHasNoErrors();
        $this->assertSame(250.0, $this->due($s, '2026-12'));
        $this->assertSame(150.0, $this->due($s, '2026-11'));
    }

    public function test_untouched_line_keeps_its_amount_and_same_total_keeps_the_invoice(): void
    {
        $s = $this->student();
        $inv = Payment::where('periode', '2026-12')->first();
        $d = $inv->details; $d[0]['amount'] = 140; $inv->update(['details' => $d, 'montant' => 140]);
        $this->save($s, '2026-12', [$this->mathLine(), $this->physLine()])->assertOk();
        $this->assertSame(200.0, $this->due($s, '2026-12'));   // 140 kept + 60
        $s2 = $this->student();
        $id = Payment::where('student_id', $s2->id)->where('periode', '2026-12')->value('id');
        $this->save($s2, '2026-12', [$this->mathLine(['stop_on' => '2026-12-31'])])->assertOk();
        $p = Payment::find($id);
        $this->assertNotSame('Annulé', $p->statut); $this->assertSame('2026-12-31', $p->details[0]['to']);
        $this->assertCount(0, $s2->fresh()->subjects);
    }

    public function test_periods_follow_the_billing_rules(): void
    {
        foreach ([[null, null, 6], ['2026-10-05', null, 6], ['2026-12-13', null, 3], ['2026-12-25', null, 0], [null, '2026-12-05', 1],
            [null, '2026-12-20', 4], ['2026-12-06', '2026-12-20', 3], ['2026-12-13', '2026-12-14', 1], [null, '2026-12-31', 6]] as [$a, $b, $n]) {
            $this->assertSame($n, StudentMonths::periods($a, $b, '2026-12'), "$a > $b");
        }
    }

    public function test_wrong_input_is_refused(): void
    {
        $s = $this->student();
        foreach ([
            [$this->mathLine(['stop_on' => '2027-01-02'])], [$this->mathLine(['start_on' => '2027-01-02'])],
            [$this->mathLine(['start_on' => '2026-12-20', 'stop_on' => '2026-12-10'])], [$this->physLine(['start_on' => null])],
            [$this->physLine(['class_id' => $this->mathClass->id])], [$this->physLine(), $this->physLine()],
            [$this->mathLine(['prix' => -1])], [$this->mathLine(['subject_id' => 999])], [['prix' => 5]],
        ] as $i => $lines) $this->assertSame(422, $this->save($s, '2026-12', $lines)->status(), "case $i");
        PeriodBilling::generateMonth('2027-01');
        $this->save($s, '2027-01', [$this->mathLine(['prix' => 5])])->assertStatus(422);
        $this->save($s, '2020-01', [$this->mathLine()])->assertStatus(422);
        $this->assertSame(0, StudentMonthEdit::count());
    }

    public function test_switch_and_month_price_are_refused_on_a_corrected_month(): void
    {
        $s = $this->student();
        $this->save($s, '2026-12', [$this->mathLine(['prix' => 100])])->assertOk();
        $this->post(route('students.switch.store', $s), ['old_subject_id' => $this->math->id, 'stop_on' => '2026-12-20', 'new_class_id' => $this->physClass->id, 'start_on' => '2026-12-21', 'new_prix' => 150])
            ->assertSessionHasErrors('stop_on');
        $this->post(route('students.discounts.store', $s), ['subject_id' => $this->math->id, 'prix' => 50, 'scope' => 'month', 'periode' => '2026-12'])->assertSessionHasErrors('periode');
    }

    public function test_teacher_cannot_open_it(): void
    {
        $s = $this->student();
        $t = User::create(['username' => 't', 'name' => 'T', 'password' => 'secret-pass', 'role' => 'Enseignant', 'is_active' => true]);
        $this->actingAs($t)->get(route('students.months', $s))->assertForbidden();
        $this->save($s, '2026-12', [$this->mathLine(['prix' => 1])])->assertForbidden();
    }
}
