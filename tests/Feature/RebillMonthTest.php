<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\PeriodBilling;
use App\Services\SessionBilling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RebillMonthTest extends TestCase
{
    use RefreshDatabase;

    public function test_dropping_a_subject_rebills_the_month_and_keeps_money(): void
    {
        Carbon::setTestNow('2026-12-02');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $fr = Subject::create(['nom' => 'Fr', 'prix' => 100]);
        $tr = Subject::create(['nom' => 'Tr', 'prix' => 100]);
        $cf = SchoolClass::create(['nom' => 'F']); $cf->setSubject($fr->id);
        $ct = SchoolClass::create(['nom' => 'T']); $ct->setSubject($tr->id);
        $s = Student::create(['nom' => 'W', 'prenom' => 'M', 'statut' => 'Actif', 'date_inscription' => '2026-11-09']);
        $s->schoolClasses()->sync([$cf->id, $ct->id]); $s->refreshPrimaryClassId();
        $s->subjects()->sync([$fr->id => ['prix' => 100], $tr->id => ['prix' => 100]]);
        PeriodBilling::recordAdvance($s, 33.33, 'Espèces', '2026-11-30');
        $inv = PeriodBilling::createInvoice($s->fresh(), '2026-12');
        $this->assertEquals(200, (float) $inv->montant);
        $this->assertEquals(33.33, (float) $inv->paye);
        // 50 cash paid on the old invoice
        $this->actingAs($u)->post(route('payments.encaisser', $inv), ['date' => '2026-12-02', 'montant' => 50]);

        // drop tracking, then rebill
        $s->schoolClasses()->sync([$cf->id]); $s->refreshPrimaryClassId();
        $s->subjects()->sync([$fr->id => ['prix' => 100]]);
        $this->post(route('students.rebill', $s))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('Annulé', $inv->fresh()->statut);
        $new = Payment::where('student_id', $s->id)->where('type', 'Mensualité')->where('periode', '2026-12')->where('statut', '!=', 'Annulé')->first();
        $this->assertEquals(100, (float) $new->montant);
        $this->assertEquals(83.33, (float) $new->paye);          // 33.33 old credit + 50 cash, both kept
        $this->assertEquals(0, SessionBilling::availableCredit($s->fresh()));
        // cash is counted once
        $this->assertEquals(83.33, (float) \App\Models\PaymentTransaction::sum('montant'));

        // nothing changed => no new invoice
        $this->post(route('students.rebill', $s));
        $this->assertSame(1, Payment::where('student_id', $s->id)->where('type', 'Mensualité')->where('periode', '2026-12')->where('statut', '!=', 'Annulé')->count());
        $this->get(route('students.show', $s))->assertOk()->assertSee(route('students.rebill', $s), false);
    }
}
