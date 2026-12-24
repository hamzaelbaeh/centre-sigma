<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\PeriodBilling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 6-period billing, per subject:
 *  - each subject starts at the later of the registration date and the start date of the class teaching it;
 *  - a class without start date is already running; a subject taught by none of the student's classes is not invoiced;
 *  - each class teaches one subject; existing invoices never change afterwards.
 */
class PeriodBillingFlowTest extends TestCase
{
    use RefreshDatabase;

    private function subject(float $prix, string $nom = null): Subject
    {
        return Subject::create(['nom' => $nom ?? 'M'.rand(1, 99999), 'prix' => $prix]);
    }

    private function klass(string $nom, ?string $debut, ?Subject $subject): SchoolClass
    {
        $c = SchoolClass::create(['nom' => $nom, 'date_debut' => $debut]);
        $c->setSubject($subject?->id);
        return $c;
    }

    /** @param SchoolClass[] $classes @param array<int, float> $prix subject_id => monthly price */
    private function student(array $classes, string $insc, array $prix): Student
    {
        $s = Student::create(['nom' => 'T', 'prenom' => 'S'.rand(1, 99999), 'statut' => 'Actif', 'date_inscription' => $insc]);
        $s->schoolClasses()->sync(collect($classes)->pluck('id')->all());
        $s->refreshPrimaryClassId();
        $s->subjects()->sync(collect($prix)->map(fn ($p) => ['prix' => $p])->all());
        return $s->fresh();
    }

    private function line(Payment $p, Subject $sub): array
    {
        return collect($p->details)->firstWhere('subject_id', $sub->id);
    }

    public function test_each_subject_starts_from_its_own_class(): void
    {
        Carbon::setTestNow('2026-11-25');
        $math = $this->subject(150, 'Maths');
        $fr = $this->subject(120, 'Français');
        $running = $this->klass('Maths A', '2026-09-01', $math);   // already running
        $later = $this->klass('Français B', '2026-11-23', $fr);    // starts after the registration

        // Sara registers on 12/11 (period 3): maths from 12/11 = 4/6; french from 23/11 (period 5) = 2/6
        $s = $this->student([$running, $later], '2026-11-12', [$math->id => 150, $fr->id => 120]);
        $p = PeriodBilling::createInvoice($s, '2026-11');
        $this->assertEquals(100.0, $this->line($p, $math)['amount']);
        $this->assertSame('2026-11-12', $this->line($p, $math)['from']);
        $this->assertEquals(40.0, $this->line($p, $fr)['amount']);
        $this->assertSame('2026-11-23', $this->line($p, $fr)['from']);
        $this->assertEquals(140.0, (float) $p->montant);
        $this->assertEquals(270.0, (float) $p->full_amount);

        // next month: both full
        $this->assertEquals(270.0, (float) PeriodBilling::createInvoice($s, '2026-12')->montant);
    }

    public function test_registration_from_the_25th_is_free_until_next_month(): void
    {
        Carbon::setTestNow('2026-11-29');
        $math = $this->subject(150);
        $c = $this->klass('Maths', null, $math);
        $late = $this->student([$c], '2026-11-25', [$math->id => 150]);
        $this->assertNull(PeriodBilling::createInvoice($late, '2026-11'));          // day 25: nothing this month
        $this->assertSame(0, PeriodBilling::generateMonth('2026-11'));
        $this->assertEquals(150.0, (float) PeriodBilling::createInvoice($late, '2026-12')->montant); // next month full

        $s24 = $this->student([$c], '2026-11-24', [$math->id => 150]);
        $this->assertEquals(50.0, (float) PeriodBilling::createInvoice($s24, '2026-11')->montant);  // day 24: period 5 = 2/6
    }

    public function test_subject_without_class_is_not_invoiced_and_class_without_date_is_running(): void
    {
        Carbon::setTestNow('2026-11-25');
        $math = $this->subject(150);
        $svt = $this->subject(100);
        $noDate = $this->klass('Maths', null, $math);

        $s = $this->student([$noDate], '2026-11-07', [$math->id => 150, $svt->id => 100]);
        $p = PeriodBilling::createInvoice($s, '2026-11');
        $this->assertEquals(125.0, $this->line($p, $math)['amount']); // from 07/11 = 5/6
        $this->assertEquals(0.0, $this->line($p, $svt)['amount']);    // no class teaches SVT
        $this->assertEquals(125.0, (float) $p->montant);

        // no class at all => no invoice
        $this->assertNull(PeriodBilling::createInvoice($this->student([], '2026-11-01', [$math->id => 150]), '2026-11'));
    }

    public function test_subject_without_its_own_class_is_never_invoiced(): void
    {
        // a class with no subject chosen does not cover the student's other subjects
        Carbon::setTestNow('2026-11-25');
        $math = $this->subject(150);
        $english = $this->subject(150);
        $noSubject = $this->klass('Ancien groupe', '2026-11-16', null);
        $this->assertNull(PeriodBilling::createInvoice($this->student([$noSubject], '2026-11-02', [$english->id => 150]), '2026-11'));

        $mathClass = $this->klass('Maths', '2026-11-01', $math);
        $s = $this->student([$mathClass, $noSubject], '2026-11-02', [$math->id => 150, $english->id => 150]);
        $p = PeriodBilling::createInvoice($s, '2026-11');
        $this->assertEquals(150.0, (float) $p->montant);              // math only
        $this->assertEquals(0.0, $this->line($p, $english)['amount']); // English: no class teaches it
    }

    public function test_a_class_needs_a_subject(): void
    {
        $admin = User::create(['username' => 'adm2', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $this->actingAs($admin)->post(route('classes.store'), ['nom' => 'Sans matière'])->assertSessionHasErrors('subject_id');
        $this->assertSame(0, \App\Models\SchoolClass::where('nom', 'Sans matière')->count());
    }

    public function test_changing_class_or_class_start_never_changes_existing_invoices(): void
    {
        Carbon::setTestNow('2026-11-25');
        $admin = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $math = $this->subject(150);
        $a = $this->klass('Maths A', '2026-09-01', $math);
        $b = $this->klass('Maths B', '2026-11-20', $math);
        $s = $this->student([$a], '2026-11-01', [$math->id => 150]);
        $inv = PeriodBilling::createInvoice($s, '2026-11');
        $before = $inv->only(['montant', 'paye', 'statut', 'details']);

        // move the student to another class, change the class start date and its subject
        $s->schoolClasses()->sync([$b->id]);
        $s->refreshPrimaryClassId();
        $this->actingAs($admin)->put(route('classes.update', $a), ['nom' => 'Maths A', 'date_debut' => '2026-11-26', 'subject_id' => $this->subject(90)->id]);

        $this->assertSame($before, $inv->fresh()->only(['montant', 'paye', 'statut', 'details']));
        // only the next invoices follow the new class
        $this->assertEquals(150.0, (float) PeriodBilling::createInvoice($s->fresh(), '2026-12')->montant);
    }

    public function test_generate_month_and_class_start(): void
    {
        Carbon::setTestNow('2026-11-19');
        $math = $this->subject(150);
        $future = $this->klass('Futur', '2026-12-07', $math);
        $s = $this->student([$future], '2026-11-02', [$math->id => 150]);

        $this->assertSame(0, PeriodBilling::generateMonth('2026-11')); // class starts in December
        $future->update(['date_debut' => '2026-11-16']);
        $this->assertSame(1, PeriodBilling::generateForClass($future->fresh()));
        $this->assertEquals(75.0, (float) Payment::where('student_id', $s->id)->first()->montant);
        $this->assertSame(0, PeriodBilling::generateMonth('2026-11')); // existing invoice is kept, never duplicated
    }

    public function test_class_form_saves_one_subject(): void
    {
        $admin = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $math = $this->subject(150, 'Maths');
        $this->actingAs($admin)->get(route('classes.create'))->assertOk()->assertSee('subject_id', false);
        $this->actingAs($admin)->post(route('classes.store'), ['nom' => 'G1', 'subject_id' => $math->id])->assertRedirect();
        $c = SchoolClass::where('nom', 'G1')->first();
        $this->assertSame([$math->id], $c->subjects()->pluck('subjects.id')->all());
        $this->actingAs($admin)->get(route('classes.index'))->assertOk()->assertSee('Maths');
        $this->actingAs($admin)->get(route('classes.edit', $c))->assertOk();
    }

    public function test_pages_render(): void
    {
        Carbon::setTestNow('2026-11-19');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $math = $this->subject(150);
        $c = $this->klass('B', '2026-11-07', $math);
        $this->actingAs($u);
        $this->get(route('classes.index'))->assertOk()->assertSee('07/11/2026');
        $this->get(route('classes.edit', $c))->assertOk()->assertSee('2026-11-07');
        $this->get(route('students.create'))->assertOk();
        $this->getJson(route('students.billing_preview', ['class_ids' => [$c->id], 'date' => '2026-11-03', 'subjects' => [$math->id => 150]]))
            ->assertOk()->assertJson(['active' => true, 'total' => 125, 'start' => '2026-11-07']);
        $this->getJson(route('students.billing_preview', ['date' => '2026-11-03', 'subjects' => [$math->id => 150]]))
            ->assertJson(['active' => false, 'total' => 0]);

        // registration: cash is kept as credit, the prorated invoice is paid from it
        $this->post(route('students.store'), ['nom' => 'N', 'prenom' => 'P', 'class_ids' => [$c->id], 'date_inscription' => '2026-11-19',
            'subjects' => [$math->id], 'subject_prix' => [$math->id => 150], 'payment_statut' => 'Soldé', 'payment_paye' => 150])->assertSessionHasNoErrors()->assertRedirect();
        $new = Student::where('nom', 'N')->first();
        $inv = Payment::where('student_id', $new->id)->where('type', 'Mensualité')->first();
        $this->assertEquals(75, (float) $inv->montant); // 19/11 = period 4 => 3/6
        $this->assertSame('Soldé', $inv->statut);
        $this->get(route('students.show', $new))->assertOk();
        $this->get(route('students.receipt', $new))->assertOk();

        $this->post(route('payments.generate', ['periode' => '2026-11']))->assertRedirect();
        $this->get(route('payments.index'))->assertOk();
        $this->get(route('payments.stats'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('reports.monthly', ['periode' => '2026-11']))->assertOk();
        $this->artisan('sigma:close-month')->assertSuccessful();
    }
}
