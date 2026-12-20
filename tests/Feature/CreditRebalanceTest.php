<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Student;
use App\Models\User;
use App\Services\PeriodBilling;
use App\Services\SessionBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditRebalanceTest extends TestCase
{
    use RefreshDatabase;

    private function pay(Student $s, string $type, string $per, float $montant, float $paye, float $in = 0, float $out = 0, float $cash = 0): Payment
    {
        $p = Payment::create(['student_id' => $s->id, 'type' => $type, 'montant' => $montant, 'paye' => $paye, 'full_amount' => $montant,
            'credit_in' => $in, 'credit_out' => $out, 'periode' => $per, 'statut' => 'Partiel']);
        $p->refreshStatut(); $p->save();
        if ($cash) PaymentTransaction::create(['payment_id' => $p->id, 'date' => '2026-10-15', 'montant' => $cash, 'mode' => 'Espèces']);
        return $p;
    }

    /** The case of a student who paid 200 in advance: Oct 50, Nov 200, Dec 200. */
    public function test_credit_goes_to_the_oldest_month_first_and_totals_do_not_change(): void
    {
        $s = Student::create(['nom' => 'ع', 'prenom' => 'م', 'statut' => 'Actif']);
        $this->pay($s, 'Acompte', '2026-10', 200, 200, 0, 200, 200);
        $oct = $this->pay($s, 'Mensualité', '2026-10', 50, 50, 50);
        $nov = $this->pay($s, 'Mensualité', '2026-11', 200, 133.33, 133.33);
        $dec = $this->pay($s, 'Mensualité', '2026-12', 200, 16.67, 16.67);
        $owedBefore = Payment::where('type', 'Mensualité')->get()->sum(fn ($p) => $p->restant);

        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $this->actingAs($u)->post(route('students.credit.rebalance', $s))->assertSessionHas('success');

        $this->assertEquals(50, (float) $oct->fresh()->paye);
        $this->assertEquals(150, (float) $nov->fresh()->paye);
        $this->assertSame('Partiel', $nov->fresh()->statut);
        $this->assertEquals(0, (float) $dec->fresh()->paye);
        $this->assertSame('Non payé', $dec->fresh()->statut);
        $owedAfter = Payment::where('type', 'Mensualité')->get()->sum(fn ($p) => $p->restant);
        $this->assertEqualsWithDelta($owedBefore, $owedAfter, 0.01);
        $this->assertEqualsWithDelta(250, $owedAfter, 0.01);
        $this->assertEquals(0, SessionBilling::availableCredit($s));

        // Running it again changes nothing.
        $this->assertSame([], PeriodBilling::rebalanceCredit($s));
    }

    public function test_cash_paid_on_an_invoice_stays_on_it(): void
    {
        $s = Student::create(['nom' => 'ع', 'prenom' => 'م', 'statut' => 'Actif']);
        $this->pay($s, 'Acompte', '2026-11', 100, 100, 0, 100, 100);
        $nov = $this->pay($s, 'Mensualité', '2026-11', 200, 0);
        $dec = $this->pay($s, 'Mensualité', '2026-12', 200, 200, 100, 0, 100); // 100 cash + 100 credit
        PeriodBilling::rebalanceCredit($s);
        $this->assertEquals(100, (float) $nov->fresh()->paye);  // credit moved to November
        $this->assertEquals(100, (float) $dec->fresh()->paye);  // December keeps its own cash
    }

    public function test_only_admins_can_rebalance(): void
    {
        $s = Student::create(['nom' => 'ع', 'prenom' => 'م', 'statut' => 'Actif']);
        User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $u = User::create(['username' => 'sec', 'name' => 'S', 'password' => 'secret-pass', 'role' => 'Secrétaire', 'is_active' => true]);
        $this->actingAs($u)->post(route('students.credit.rebalance', $s))->assertForbidden();
    }
}
