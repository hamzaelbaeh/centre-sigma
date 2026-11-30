<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\SessionBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentAdvanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_advance_is_recorded_as_credit(): void
    {
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $s = Student::create(['nom' => 'M', 'prenom' => 'A', 'statut' => 'Actif', 'date_inscription' => '2026-11-09']);
        $this->actingAs($u)->get(route('students.show', $s))->assertOk()->assertSee(route('students.advance', $s), false);
        $this->post(route('students.advance', $s), ['date' => '2026-11-30', 'montant' => 86.67, 'mode' => 'Espèces'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $p = Payment::where('student_id', $s->id)->where('type', 'Acompte')->first();
        $this->assertEquals(86.67, (float) $p->montant);
        $this->assertEquals(86.67, (float) $p->transactions()->sum('montant'));
        $this->assertEquals(86.67, SessionBilling::availableCredit($s->fresh()));
    }
}
