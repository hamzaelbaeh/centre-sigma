<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardCollectedTest extends TestCase
{
    use RefreshDatabase;

    private function pay(Student $s, string $type, string $per, float $montant, float $paye, string $statut = 'Soldé', array $extra = []): Payment
    {
        return Payment::create(['student_id' => $s->id, 'type' => $type, 'periode' => $per, 'montant' => $montant,
            'paye' => $paye, 'statut' => $statut] + $extra);
    }

    private function tx(Payment $p, string $date, float $m): void
    {
        PaymentTransaction::create(['payment_id' => $p->id, 'date' => $date, 'montant' => $m, 'mode' => 'Espèces']);
    }

    public function test_collected_is_split_into_paid_now_advance_and_waiting(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $mk = fn ($n) => Student::create(['nom' => $n, 'prenom' => 'P', 'statut' => 'Actif', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-10-01']);

        // A: paid November + December in November -> December is "advance from last month"
        $a = $mk('A');
        $this->tx($this->pay($a, 'Mensualité', '2026-11', 150, 150), '2026-11-05', 150);
        $this->tx($this->pay($a, 'Acompte', '2026-11', 150, 150, 'Soldé', ['credit_out' => 150]), '2026-11-05', 150);
        $this->pay($a, 'Mensualité', '2026-12', 150, 150, 'Soldé', ['credit_in' => 150]);

        // B: paid in November, class not started, no invoice yet -> "waiting"
        $b = $mk('B');
        $this->tx($this->pay($b, 'Acompte', '2026-11', 260, 260, 'Soldé', ['credit_out' => 260]), '2026-11-10', 260);

        // C: paid December in December; part of it sits on a cancelled (rebilled) invoice -> still counted once
        $c = $mk('C');
        $this->tx($this->pay($c, 'Mensualité', '2026-12', 200, 50, 'Annulé'), '2026-12-03', 50);
        $this->pay($c, 'Acompte', '2026-12', 50, 50, 'Soldé', ['credit_out' => 50]);
        $this->tx($this->pay($c, 'Mensualité', '2026-12', 200, 200, 'Soldé', ['credit_in' => 50]), '2026-12-04', 150);

        // D: no December invoice, paid November late (in December) -> paid now, not waiting
        $d = $mk('D');
        $this->tx($this->pay($d, 'Mensualité', '2026-11', 100, 100), '2026-12-02', 100);

        $kpi = $this->actingAs($u)->get(route('dashboard'))->assertOk()
            ->assertSee('خلصو وباقي ما بدا القسم ديالهم')->viewData('kpi');

        $this->assertEqualsWithDelta(300, $kpi['paid_now'], 0.01);  // C 200 + D 100
        $this->assertEqualsWithDelta(150, $kpi['carry'], 0.01);     // A
        $this->assertEqualsWithDelta(260, $kpi['waiting'], 0.01);   // B
        $this->assertEqualsWithDelta(710, $kpi['paid'], 0.01);      // sum of the three
        $this->assertEqualsWithDelta(300, $kpi['cash'], 0.01);      // all cash dated in December
        $this->assertEqualsWithDelta(350, $kpi['due'], 0.01);       // December invoices only, no Acompte
        $this->assertEqualsWithDelta(0, $kpi['rest'], 0.01);
        // December's own due only: A by advance, C in cash; D's late November and B's waiting money stay out
        $this->assertEqualsWithDelta(350, $kpi['own_paid'], 0.01);
        $this->assertEqualsWithDelta(150, $kpi['own_before'], 0.01);
        $this->assertEqualsWithDelta(200, $kpi['own_now'], 0.01);
        $this->assertEqualsWithDelta(0, $kpi['own_after'], 0.01);
        $this->assertEqualsWithDelta(100, $kpi['late'], 0.01);
        $this->assertEqualsWithDelta(260, $kpi['ahead'], 0.01);
    }

    public function test_own_month_card_separates_late_and_later_payments(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $s = Student::create(['nom' => 'E', 'prenom' => 'P', 'statut' => 'Actif', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-10-01']);
        // November 200: 50 in November, 100 late in December. December 200: 80 in December.
        $nov = $this->pay($s, 'Mensualité', '2026-11', 200, 150, 'Partiel');
        $this->tx($nov, '2026-11-10', 50);
        $this->tx($nov, '2026-12-05', 100);
        $this->tx($this->pay($s, 'Mensualité', '2026-12', 200, 80, 'Partiel'), '2026-12-05', 80);

        $dec = $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee('المحصل من واجب')->viewData('kpi');
        $this->assertEqualsWithDelta(180, $dec['paid'], 0.01);
        $this->assertEqualsWithDelta(80, $dec['own_paid'], 0.01);
        $this->assertEqualsWithDelta(80, $dec['own_now'], 0.01);
        $this->assertEqualsWithDelta(100, $dec['late'], 0.01);
        $this->assertEqualsWithDelta(0, $dec['ahead'], 0.01);
        $this->assertEqualsWithDelta(40, $dec['rate'], 0.01);

        $novK = $this->get(route('dashboard', ['p' => 'prev']))->assertOk()->viewData('kpi');
        $this->assertEqualsWithDelta(150, $novK['own_paid'], 0.01);
        $this->assertEqualsWithDelta(50, $novK['own_now'], 0.01);
        $this->assertEqualsWithDelta(100, $novK['own_after'], 0.01);
    }

    public function test_waiting_money_moves_to_advance_in_the_month_the_class_starts(): void
    {
        Carbon::setTestNow('2027-01-25 10:00:00');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $b = Student::create(['nom' => 'B', 'prenom' => 'P', 'statut' => 'Actif', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-11-10']);
        $this->tx($this->pay($b, 'Acompte', '2026-11', 260, 260, 'Soldé', ['credit_out' => 260]), '2026-11-10', 260);

        // December: class not started -> waiting
        $dec = $this->actingAs($u)->get(route('dashboard', ['p' => 'month', 'm' => '2026-12']))->assertOk()->viewData('kpi');
        $this->assertEqualsWithDelta(260, $dec['waiting'], 0.01);
        $this->assertEqualsWithDelta(0, $dec['carry'], 0.01);

        // class starts on 20 January: January invoice uses the credit -> advance from last month
        $this->pay($b, 'Mensualité', '2027-01', 100, 100, 'Soldé', ['credit_in' => 100]);
        $jan = $this->get(route('dashboard', ['p' => 'month', 'm' => '2027-01']))->assertOk()->viewData('kpi');
        $this->assertEqualsWithDelta(260, $jan['carry'], 0.01);
        $this->assertEqualsWithDelta(0, $jan['waiting'], 0.01);
        $this->assertEqualsWithDelta(0, $jan['paid_now'], 0.01);
    }

    public function test_excess_of_an_old_invoice_used_by_this_month_is_not_late_money(): void
    {
        Carbon::setTestNow('2026-12-31 10:00:00');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $s = Student::create(['nom' => 'F', 'prenom' => 'P', 'statut' => 'Actif', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-11-01']);
        // 150 paid in December on the November invoice, rebilled to 100: the other 50 became credit used by December
        $this->tx($this->pay($s, 'Mensualité', '2026-11', 100, 100), '2026-12-05', 150);
        $this->pay($s, 'Acompte', '2026-11', 50, 50, 'Soldé', ['credit_out' => 50]);
        $this->pay($s, 'Mensualité', '2026-12', 100, 50, 'Partiel', ['credit_in' => 50]);

        $dec = $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertDontSee('خلصوه من بعد هاد المدة')->viewData('kpi');
        $this->assertEqualsWithDelta(50, $dec['own_paid'], 0.01);
        $this->assertEqualsWithDelta(50, $dec['own_now'], 0.01);
        $this->assertEqualsWithDelta(0, $dec['own_after'], 0.01);
        $this->assertEqualsWithDelta(100, $dec['late'], 0.01);
        $this->assertEqualsWithDelta(0, $dec['ahead'], 0.01);
    }

    public function test_a_correction_on_an_old_invoice_keeps_the_month_card_adding_up(): void
    {
        Carbon::setTestNow('2026-12-31 10:00:00');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $mk = fn ($n) => Student::create(['nom' => $n, 'prenom' => 'P', 'statut' => 'Actif', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-11-01']);
        // G: 150 typed on the November invoice of 100, the 50 too much taken back in December. December paid 150.
        $g = $mk('G');
        $nov = $this->pay($g, 'Mensualité', '2026-11', 100, 100);
        $this->tx($nov, '2026-11-05', 150);
        $this->tx($nov, '2026-12-17', -50);
        $this->tx($this->pay($g, 'Mensualité', '2026-12', 150, 150), '2026-12-05', 150);
        // H: November paid late, December in time.
        $h = $mk('H');
        $this->tx($this->pay($h, 'Mensualité', '2026-11', 80, 80), '2026-12-06', 80);
        $this->tx($this->pay($h, 'Mensualité', '2026-12', 80, 80), '2026-12-06', 80);

        $dec = $this->actingAs($u)->get(route('dashboard'))->assertOk()->viewData('kpi');
        $this->assertEqualsWithDelta(230, $dec['own_paid'], 0.01);
        $this->assertEqualsWithDelta(230, $dec['own_now'], 0.01);
        $this->assertEqualsWithDelta(0, $dec['own_after'], 0.01);
        $this->assertEqualsWithDelta(80, $dec['late'], 0.01);
        $this->assertEqualsWithDelta(0, $dec['ahead'], 0.01);

        foreach ([['p' => 'prev'], ['p' => 'month', 'm' => '2026-12']] as $q) {
            $k = $this->get(route('dashboard', $q))->assertOk()->viewData('kpi');
            $this->assertEqualsWithDelta($k['own_paid'], $k['own_before'] + $k['own_now'] + $k['own_after'], 0.01);
        }
        $nov = $this->get(route('dashboard', ['p' => 'prev']))->viewData('kpi');
        $this->assertEqualsWithDelta(100, $nov['own_now'], 0.01);
        $this->assertEqualsWithDelta(80, $nov['own_after'], 0.01);
    }
}
