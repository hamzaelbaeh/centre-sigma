<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestoreCancelledInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::create(['username' => 'sec', 'name' => 'S', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
    }

    private function invoice(Student $s, string $per, float $montant, string $statut, float $paye = 0, float $in = 0): Payment
    {
        return Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'montant' => $montant, 'paye' => $paye,
            'full_amount' => $montant, 'credit_in' => $in, 'credit_out' => 0, 'periode' => $per, 'statut' => $statut]);
    }

    /** The real case: November cancelled (33,33) comes back; old December stays cancelled because a new one exists. */
    public function test_restores_one_invoice_and_keeps_the_month_with_a_new_invoice_cancelled(): void
    {
        $s = Student::create(['nom' => 'ا', 'prenom' => 'خ', 'statut' => 'Actif']);
        $other = Student::create(['nom' => 'ب', 'prenom' => 'م', 'statut' => 'Actif']);
        $nov = $this->invoice($s, '2026-11', 33.33, 'Annulé');
        $decOld = $this->invoice($s, '2026-12', 150, 'Annulé');
        $decNew = $this->invoice($s, '2026-12', 150, 'Non payé');
        $otherNov = $this->invoice($other, '2026-11', 100, 'Annulé');

        $this->actingAs($this->user())
            ->post(route('students.payments.restore', $s), ['payment_id' => $nov->id])
            ->assertSessionHas('success');

        $this->assertSame('Non payé', $nov->fresh()->statut);
        $this->assertEquals(33.33, (float) $nov->fresh()->montant);

        $this->post(route('students.payments.restore', $s), ['payment_id' => $decOld->id])
            ->assertSessionHasErrors('payment_id');
        $this->assertSame('Annulé', $decOld->fresh()->statut);
        $this->assertSame('Non payé', $decNew->fresh()->statut);

        // Another student's invoice is untouched, and cannot be restored through this student.
        $this->post(route('students.payments.restore', $s), ['payment_id' => $otherNov->id])
            ->assertSessionHasErrors('payment_id');
        $this->assertSame('Annulé', $otherNov->fresh()->statut);
    }

    public function test_partly_paid_invoice_comes_back_as_partiel(): void
    {
        $s = Student::create(['nom' => 'ا', 'prenom' => 'خ', 'statut' => 'Actif']);
        Payment::create(['student_id' => $s->id, 'type' => 'Acompte', 'montant' => 50, 'paye' => 50, 'full_amount' => 50,
            'credit_in' => 0, 'credit_out' => 50, 'periode' => '2026-10', 'statut' => 'Soldé']);
        $p = $this->invoice($s, '2026-11', 150, 'Annulé', 50, 50);   // 50 paid from credit, credit still free

        $this->actingAs($this->user())->post(route('students.payments.restore', $s), ['payment_id' => $p->id])
            ->assertSessionHas('success');
        $this->assertSame('Partiel', $p->fresh()->statut);
    }

    public function test_refused_when_cash_was_moved_to_credit_or_credit_was_used_elsewhere(): void
    {
        $s = Student::create(['nom' => 'ا', 'prenom' => 'خ', 'statut' => 'Actif']);
        $withCash = $this->invoice($s, '2026-10', 150, 'Annulé', 50);
        PaymentTransaction::create(['payment_id' => $withCash->id, 'date' => '2026-10-15', 'montant' => 50, 'mode' => 'Espèces']);
        $withCredit = $this->invoice($s, '2026-11', 150, 'Annulé', 50, 50);  // no free credit left

        $this->actingAs($this->user());
        $this->post(route('students.payments.restore', $s), ['payment_id' => $withCash->id])->assertSessionHasErrors('payment_id');
        $this->post(route('students.payments.restore', $s), ['payment_id' => $withCredit->id])->assertSessionHasErrors('payment_id');
        $this->assertSame('Annulé', $withCash->fresh()->statut);
        $this->assertSame('Annulé', $withCredit->fresh()->statut);
    }

    public function test_edit_page_shows_the_restore_button_only_where_allowed(): void
    {
        $s = Student::create(['nom' => 'ا', 'prenom' => 'خ', 'statut' => 'Actif']);
        $this->invoice($s, '2026-11', 33.33, 'Annulé');
        $this->invoice($s, '2026-12', 150, 'Annulé');
        $this->invoice($s, '2026-12', 150, 'Non payé');

        $html = $this->actingAs($this->user())->get(route('students.edit', $s))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, route('students.payments.restore', $s)));
        $this->assertStringContainsString('Mois déjà facturé', $html);
    }
}
