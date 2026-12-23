<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartureBalanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_balance_ignores_cancelled_invoices_and_follows_later_payments(): void
    {
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $s = Student::create(['nom' => 'بجي', 'prenom' => 'صفوان', 'statut' => 'Actif']);
        $mk = fn ($per, $m, $p, $st) => Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'montant' => $m, 'paye' => $p, 'full_amount' => $m, 'credit_in' => 0, 'credit_out' => 0, 'periode' => $per, 'statut' => $st]);
        $mk('2026-11', 175, 100, 'Partiel');
        $mk('2026-12', 175, 50, 'Annulé');
        $dec = $mk('2026-12', 87.5, 50, 'Partiel');

        $this->actingAs($u)->post(route('departures.store'), ['student_id' => $s->id, 'date_sortie' => '2026-12-15', 'statut' => 'Abandonné'])->assertRedirect();
        $this->assertSame(112.5, (float) \App\Models\Departure::first()->solde_du);
        $this->actingAs($u)->get(route('departures.index'))->assertOk()->assertSee('112,50');

        // paid later: the list shows what is still owed today
        $dec->update(['paye' => 87.5, 'statut' => 'Soldé']);
        $this->actingAs($u)->get(route('departures.index'))->assertOk()->assertSee('75,00')->assertDontSee('112,50');
    }
}
