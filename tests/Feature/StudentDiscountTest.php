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

class StudentDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function setup2(): array
    {
        Carbon::setTestNow('2026-12-02');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $fr = Subject::create(['nom' => 'Fr', 'prix' => 150]);
        $tr = Subject::create(['nom' => 'Tr', 'prix' => 150]);
        $cf = SchoolClass::create(['nom' => 'F']); $cf->setSubject($fr->id);
        $ct = SchoolClass::create(['nom' => 'T']); $ct->setSubject($tr->id);
        $s = Student::create(['nom' => 'S', 'prenom' => 'X', 'statut' => 'Actif', 'date_inscription' => '2026-11-01']);
        $s->schoolClasses()->sync([$cf->id, $ct->id]); $s->refreshPrimaryClassId();
        $s->subjects()->sync([$fr->id => ['prix' => 150], $tr->id => ['prix' => 150]]);
        return [$u, $s->fresh(), $fr, $tr];
    }

    public function test_one_month_price_and_rebill_now(): void
    {
        [$u, $s, $fr, $tr] = $this->setup2();
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $this->assertEquals(300, (float) $inv->montant);
        $this->actingAs($u)->get(route('students.show', $s))->assertOk()->assertSee(route('students.discounts.store', $s), false);
        $this->post(route('students.discounts.store', $s), ['subject_id' => $fr->id, 'prix' => 100, 'scope' => 'month', 'periode' => '2026-12', 'rebill' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('Annulé', $inv->fresh()->statut);
        $new = Payment::where('student_id', $s->id)->where('periode', '2026-12')->where('statut', '!=', 'Annulé')->first();
        $this->assertEquals(250, (float) $new->montant);
        $line = collect($new->details)->firstWhere('subject_id', $fr->id);
        $this->assertEquals(100, (float) $line['monthly']);          // only the new price is shown
        // next month back to normal
        $this->assertEquals(300, (float) PeriodBilling::createInvoice($s->fresh(), '2027-01')->montant);
    }

    public function test_permanent_price_without_rebill(): void
    {
        [$u, $s, $fr, $tr] = $this->setup2();
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $this->actingAs($u)->post(route('students.discounts.store', $s), ['subject_id' => $tr->id, 'prix' => 100, 'scope' => 'permanent'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Non payé', $inv->fresh()->statut);         // current invoice untouched
        $this->assertEquals(250, (float) PeriodBilling::createInvoice($s->fresh(), '2027-01')->montant);
        $this->assertEquals(100, (float) $s->fresh()->subjects->firstWhere('id', $tr->id)->pivot->prix);
    }
}
