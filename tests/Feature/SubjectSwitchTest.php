<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectSwitch;
use App\Models\User;
use App\Services\PeriodBilling;
use App\Services\SessionBilling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Changing a subject with a stop date and a start date: past months stay, the switch month is shared, next months are the new subject. */
class SubjectSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Subject $math;
    private Subject $phys;
    private SchoolClass $mathClass;
    private SchoolClass $physClass;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-27');
        $this->admin = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $this->math = Subject::create(['nom' => 'Maths', 'prix' => 150]);
        $this->phys = Subject::create(['nom' => 'Physique', 'prix' => 150]);
        $this->mathClass = SchoolClass::create(['nom' => 'M', 'date_debut' => '2026-10-15']); $this->mathClass->setSubject($this->math->id);
        $this->physClass = SchoolClass::create(['nom' => 'P', 'date_debut' => '2026-11-01']); $this->physClass->setSubject($this->phys->id);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function student(string $insc = '2026-10-01', float $prix = 150): Student
    {
        $s = Student::create(['nom' => 'N', 'prenom' => 'P', 'statut' => 'Actif', 'date_inscription' => $insc]);
        $s->schoolClasses()->sync([$this->mathClass->id]); $s->refreshPrimaryClassId();
        $s->subjects()->sync([$this->math->id => ['prix' => $prix]]);
        return $s->fresh();
    }

    private function change(Student $s, array $over = [])
    {
        return $this->post(route('students.switch.store', $s), $this->form($over));
    }

    private function form(array $over = []): array
    {
        return $over + ['old_subject_id' => $this->math->id, 'stop_on' => '2026-12-20', 'new_class_id' => $this->physClass->id, 'start_on' => '2026-12-21', 'new_prix' => 150];
    }

    private function invoice(Student $s, string $periode): ?Payment
    {
        $all = Payment::where('student_id', $s->id)->where('type', 'Mensualité')->where('periode', $periode)->where('statut', '!=', 'Annulé')->get();
        $this->assertLessThanOrEqual(1, $all->count());
        return $all->first();
    }

    /** subject name => amount, lines at 0 left out */
    private function lines(?Payment $p): array
    {
        return collect($p?->details)->filter(fn ($l) => $l['amount'] > 0)->mapWithKeys(fn ($l) => [$l['subject'] => (float) $l['amount']])->all();
    }

    public function test_switch_shares_the_month_keeps_the_past_and_the_money(): void
    {
        $s = $this->student();
        PeriodBilling::recordAdvance($s, 150, 'Espèces', '2026-10-15');
        foreach (['2026-10', '2026-11', '2026-12'] as $p) PeriodBilling::createInvoice($s->fresh(), $p);
        $before = Payment::whereIn('periode', ['2026-10', '2026-11'])->orderBy('id')->get()->toArray();
        $december = $this->invoice($s, '2026-12')->id;

        $this->change($s)->assertSessionHasNoErrors()->assertRedirect();
        $s = $s->fresh();
        $this->assertSame([$this->phys->id], $s->subjects->pluck('id')->all());
        $this->assertSame([$this->physClass->id], $s->schoolClasses->pluck('id')->all());
        $this->assertSame($this->physClass->id, (int) $s->class_id);

        // same total: the same invoice, shared between the two subjects
        $dec = $this->invoice($s, '2026-12');
        $this->assertSame($december, $dec->id);
        $this->assertEquals(150, (float) $dec->montant);
        $this->assertEquals(['Maths' => 100.0, 'Physique' => 50.0], $this->lines($dec));
        $this->assertEquals(150, (float) $dec->full_amount);
        $this->assertEquals($before, Payment::whereIn('periode', ['2026-10', '2026-11'])->orderBy('id')->get()->toArray());

        // a later edit of the student changes nothing
        $this->put(route('students.update', $s), ['nom' => 'N', 'prenom' => 'P', 'statut' => 'Actif', 'date_inscription' => '2026-10-01',
            'class_ids_sync' => 1, 'class_ids' => [$this->physClass->id], 'subjects' => [$this->phys->id], 'subject_prix' => [$this->phys->id => 150]])->assertSessionHasNoErrors();
        $this->assertEquals($before, Payment::whereIn('periode', ['2026-10', '2026-11'])->orderBy('id')->get()->toArray());
        $this->assertEquals(['Maths' => 100.0, 'Physique' => 50.0], $this->lines($this->invoice($s, '2026-12')));
        $this->assertEquals(375, (float) Payment::where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->sum('montant'));
        $this->assertEquals(150, (float) PaymentTransaction::sum('montant'));

        // January: only the new subject
        Carbon::setTestNow('2027-01-02');
        $this->assertEquals(['Physique' => 150.0], $this->lines(PeriodBilling::createInvoice($s->fresh(), '2027-01')));
    }

    public function test_an_active_student_switching_after_the_25th_still_pays_a_full_month(): void
    {
        $s = $this->student();
        PeriodBilling::createInvoice($s, '2026-12');
        $this->change($s, ['stop_on' => '2026-12-25', 'start_on' => '2026-12-28'])->assertSessionHasNoErrors();
        $this->assertEquals(['Maths' => 125.0, 'Physique' => 25.0], $this->lines($this->invoice($s, '2026-12')));
    }

    public function test_a_student_registered_in_the_month_pays_only_from_registration(): void
    {
        $s = $this->student('2026-12-06');       // 5 periods
        PeriodBilling::createInvoice($s, '2026-12');
        $this->change($s)->assertSessionHasNoErrors();
        $this->assertEquals(['Maths' => 75.0, 'Physique' => 50.0], $this->lines($this->invoice($s, '2026-12')));
    }

    public function test_new_price_rebills_the_month_and_keeps_cash(): void
    {
        $s = $this->student();
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $this->post(route('payments.encaisser', $inv), ['date' => '2026-12-02', 'montant' => 120]);
        $this->change($s, ['new_prix' => 120])->assertSessionHasNoErrors();
        $dec = $this->invoice($s, '2026-12');
        $this->assertEquals(['Maths' => 100.0, 'Physique' => 40.0], $this->lines($dec));
        $this->assertEquals(120, (float) $dec->paye);
        $this->assertEquals(0, SessionBilling::availableCredit($s->fresh()));
        $this->assertEquals(120, (float) PaymentTransaction::sum('montant'));
    }

    public function test_new_subject_next_month_keeps_the_old_one_for_the_whole_month(): void
    {
        $this->physClass->update(['date_debut' => '2027-01-05']);    // the class starts later than the date asked
        $s = $this->student();
        PeriodBilling::createInvoice($s, '2026-12');
        $this->change($s)->assertSessionHasNoErrors();
        $this->assertEquals(['Maths' => 150.0], $this->lines($this->invoice($s, '2026-12')));
        Carbon::setTestNow('2027-01-06');
        $this->assertEquals(['Physique' => 150.0], $this->lines(PeriodBilling::createInvoice($s->fresh(), '2027-01')));
    }

    public function test_other_subjects_are_untouched_and_switching_back_works(): void
    {
        $fr = Subject::create(['nom' => 'Fr', 'prix' => 90]);
        $cf = SchoolClass::create(['nom' => 'F']); $cf->setSubject($fr->id);
        $s = $this->student();
        $s->schoolClasses()->attach($cf->id); $s->subjects()->attach($fr->id, ['prix' => 90]);
        PeriodBilling::createInvoice($s->fresh(), '2026-12');
        $this->change($s, ['stop_on' => '2026-12-05', 'start_on' => '2026-12-06'])->assertSessionHasNoErrors();
        $this->assertEquals(['Maths' => 25.0, 'Physique' => 125.0, 'Fr' => 90.0], $this->lines($this->invoice($s, '2026-12')));

        $this->change($s->fresh(), ['old_subject_id' => $this->phys->id, 'new_class_id' => $this->mathClass->id, 'stop_on' => '2026-12-20', 'start_on' => '2026-12-21'])->assertSessionHasNoErrors();
        $dec = $this->invoice($s, '2026-12');
        $this->assertEquals(240, (float) $dec->montant);
        $this->assertEquals(75.0, collect($dec->details)->where('subject', 'Maths')->sum('amount'));
        $this->assertEquals(75.0, collect($dec->details)->where('subject', 'Physique')->sum('amount'));
    }

    public function test_undo_brings_the_old_subject_back(): void
    {
        $s = $this->student();
        foreach (['2026-11', '2026-12'] as $p) PeriodBilling::createInvoice($s->fresh(), $p);
        $this->change($s);
        $this->delete(route('students.switch.destroy', [$s, SubjectSwitch::first()]))->assertSessionHasNoErrors();
        $s = $s->fresh();
        $this->assertSame([$this->math->id], $s->subjects->pluck('id')->all());
        $this->assertSame([$this->mathClass->id], $s->schoolClasses->pluck('id')->all());
        $this->assertEquals(['Maths' => 150.0], $this->lines($this->invoice($s, '2026-12')));
        $this->assertEquals(['Maths' => 150.0], $this->lines($this->invoice($s, '2026-11')));
    }

    public function test_preview_saves_nothing_and_bad_dates_are_refused(): void
    {
        $s = $this->student();
        PeriodBilling::createInvoice($s, '2026-12');
        $j = $this->getJson(route('students.switch.preview', $s).'?'.http_build_query($this->form()))->assertOk()->json();
        $this->assertSame(['2026-12', '2027-01'], array_column($j['months'], 'periode'));
        $this->assertEquals([150, 150], array_column($j['months'], 'total'));
        $this->assertSame(0, SubjectSwitch::count());
        $this->assertSame([$this->math->id], $s->fresh()->subjects->pluck('id')->all());

        $this->change($s, ['start_on' => '2026-12-10'])->assertSessionHasErrors('start_on');
        $this->change($s, ['new_class_id' => $this->mathClass->id])->assertSessionHasErrors('new_class_id');
        $this->change($s, ['stop_on' => '2026-09-01'])->assertSessionHasErrors('stop_on');
        $this->assertSame(0, SubjectSwitch::count());
    }

    public function test_unticking_a_subject_leaves_past_invoices(): void
    {
        $s = $this->student();
        foreach (['2026-11', '2026-12'] as $p) PeriodBilling::createInvoice($s->fresh(), $p);
        $this->put(route('students.update', $s), ['nom' => 'N', 'prenom' => 'P', 'statut' => 'Actif', 'date_inscription' => '2026-10-01',
            'class_ids_sync' => 1, 'class_ids' => [$this->physClass->id], 'subjects' => [$this->phys->id], 'subject_prix' => [$this->phys->id => 120]]);
        $this->assertEquals(['Maths' => 150.0], $this->lines($this->invoice($s, '2026-11')));
        $this->assertEquals(['Physique' => 120.0], $this->lines($this->invoice($s, '2026-12')));
    }

    public function test_pages_show_the_change(): void
    {
        $s = $this->student();
        $this->get(route('students.edit', $s))->assertOk()->assertSee(route('students.switch.store', $s), false);
        $this->change($s);
        $this->get(route('students.edit', $s))->assertOk()->assertSee('20/12/2026');
        $this->get(route('students.show', $s))->assertOk()->assertSee('20/12/2026');
        $this->get('/activite?du=2026-12-27&au=2026-12-27')->assertOk()->assertSee('تبديل مادة');
    }
}
