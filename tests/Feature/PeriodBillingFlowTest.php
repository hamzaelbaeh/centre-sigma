<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Services\PeriodBilling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeriodBillingFlowTest extends TestCase
{
    use RefreshDatabase;

    private function student(?SchoolClass $c, string $insc, array $prix): Student
    {
        $s = Student::create(['nom' => 'T', 'prenom' => 'S'.rand(1, 99999), 'statut' => 'Actif', 'class_id' => $c?->id, 'date_inscription' => $insc]);
        $sync = [];
        foreach ($prix as $p) { $sub = Subject::create(['nom' => 'M'.rand(1, 99999), 'prix' => $p]); $sync[$sub->id] = ['prix' => $p]; }
        $s->subjects()->sync($sync);
        return $s->fresh();
    }

    public function test_flow(): void
    {
        Carbon::setTestNow('2026-11-19');
        $inactive = SchoolClass::create(['nom' => 'A']);
        $active = SchoolClass::create(['nom' => 'B', 'date_debut' => '2026-10-01']);
        $later = SchoolClass::create(['nom' => 'C', 'date_debut' => '2026-11-12']);

        // no class / inactive class => no invoice
        $this->assertNull(PeriodBilling::createInvoice($this->student(null, '2026-11-01', [150]), '2026-11'));
        $this->assertNull(PeriodBilling::createInvoice($this->student($inactive, '2026-11-01', [150]), '2026-11'));

        // registration on the 7th in an active class: 5/6
        $p = PeriodBilling::createInvoice($this->student($active, '2026-11-07', [150, 130]), '2026-11');
        $this->assertEquals(233.33, (float) $p->montant);
        $this->assertEquals(280, (float) $p->full_amount);

        // registered before class start (12th => period 3) => 4/6
        $s = $this->student($later, '2026-11-02', [150]);
        $this->assertEquals(100, (float) PeriodBilling::createInvoice($s, '2026-11')->montant);
        // next month full
        $this->assertEquals(150, (float) PeriodBilling::createInvoice($s, '2026-12')->montant);

        // generateMonth skips inactive + existing
        $n = PeriodBilling::generateMonth('2026-11');
        $this->assertSame(0, $n);
        // class becomes active => generateForClass creates its students' missing invoices
        $inactive->update(['date_debut' => '2026-11-16']);
        $this->assertSame(1, PeriodBilling::generateForClass($inactive->fresh()));
        $this->assertEquals(75, (float) Payment::latest('id')->first()->montant);
    }

    public function test_pages_render(): void
    {
        Carbon::setTestNow('2026-11-19');
        $u = \App\Models\User::create(['username' => 'adm', 'name' => 'A', 'email' => 'a@a.a', 'password' => bcrypt('x'), 'role' => 'admin', 'is_active' => true]);
        $c = SchoolClass::create(['nom' => 'B', 'date_debut' => '2026-11-07']);
        $s = $this->student($c, '2026-11-03', [150]);
        $sub = $s->subjects->first();
        $this->actingAs($u);
        $this->get(route('classes.index'))->assertOk()->assertSee('07/11/2026');
        $this->get(route('classes.create'))->assertOk()->assertSee('date_debut');
        $this->get(route('classes.edit', $c))->assertOk()->assertSee('2026-11-07');
        $this->get(route('students.create'))->assertOk();
        $r = $this->getJson(route('students.billing_preview', ['class_id' => $c->id, 'date' => '2026-11-03', 'subjects' => [$sub->id => 150]]));
        $r->assertOk()->assertJson(['active' => true, 'total' => 125, 'start' => '2026-11-07']);
        $this->getJson(route('students.billing_preview', ['date' => '2026-11-03', 'subjects' => [$sub->id => 150]]))->assertJson(['active' => false, 'total' => 0]);
        // registration in active class creates the prorated invoice; then show + receipt render
        $this->post(route('students.store'), ['nom' => 'N', 'prenom' => 'P', 'class_id' => $c->id, 'date_inscription' => '2026-11-19',
            'subjects' => [$sub->id], 'subject_prix' => [$sub->id => 150], 'payment_statut' => 'Soldé'])->assertRedirect();
        $new = Student::where('nom', 'N')->first();
        $inv = Payment::where('student_id', $new->id)->first();
        $this->assertEquals(75, (float) $inv->montant);
        $this->assertEquals(75, (float) $inv->paye);
        $this->assertSame('Soldé', $inv->statut);
        $this->get(route('students.show', $new))->assertOk();
        $this->get(route('students.receipt', $new))->assertOk();
        // inactive class: no invoice; paying at registration is refused
        $ina = SchoolClass::create(['nom' => 'X']);
        $this->post(route('students.store'), ['nom' => 'Q', 'prenom' => 'P', 'class_id' => $ina->id, 'subjects' => [$sub->id], 'payment_statut' => 'Soldé'])
            ->assertSessionHasErrors('payment_statut');
        $this->post(route('students.store'), ['nom' => 'Q', 'prenom' => 'P', 'class_id' => $ina->id, 'subjects' => [$sub->id], 'payment_statut' => 'Non payé'])->assertRedirect();
        $q = Student::where('nom', 'Q')->first();
        $this->assertSame(0, Payment::where('student_id', $q->id)->count());
        $this->get(route('students.receipt', $q))->assertOk();
        $this->post(route('payments.generate', ['periode' => '2026-11']))->assertRedirect();
        $this->get(route('payments.index'))->assertOk();
        $this->get(route('payments.stats'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('reports.monthly', ['periode' => '2026-11']))->assertOk();
        $this->artisan('sigma:close-month')->assertSuccessful();
    }
}
