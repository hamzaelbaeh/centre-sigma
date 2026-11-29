<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Student;
use App\Models\User;
use App\Services\SessionBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['username' => 'admin', 'name' => 'Admin', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
    }

    private function secretary(): User
    {
        return User::create(['username' => 'sec', 'name' => 'Sec', 'password' => 'secret-pass', 'role' => 'Secrétaire', 'is_active' => true]);
    }

    private function student(): Student
    {
        return Student::create(['nom' => 'Test', 'prenom' => 'Eleve', 'statut' => 'Actif', 'matricule' => 'T-1']);
    }

    private function invoice(Student $s, float $montant, float $paye = 0): Payment
    {
        return Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'montant' => $montant, 'paye' => $paye,
            'periode' => '2026-12', 'statut' => $paye >= $montant ? 'Soldé' : ($paye > 0 ? 'Partiel' : 'Non payé'),
            'credit_in' => 0, 'credit_out' => 0]);
    }

    public function test_secretary_cannot_open_admin_pages_or_promote_herself(): void
    {
        $this->admin();
        $sec = $this->secretary();

        foreach (['/users', '/settings', '/years', '/staff', '/staff-payroll', '/payroll-teachers'] as $uri) {
            $this->actingAs($sec)->get($uri)->assertForbidden();
        }
        $this->actingAs($sec)->put("/users/{$sec->id}", ['username' => 'sec', 'name' => 'Sec', 'role' => 'Administrateur', 'is_active' => 1])
            ->assertForbidden();
        $this->assertSame('Secrétaire', $sec->fresh()->role);

        // Day-to-day pages stay open.
        $this->actingAs($sec)->get('/students')->assertOk();
        $this->actingAs($sec)->get('/payments')->assertOk();
    }

    public function test_admin_keeps_access_and_cannot_lock_himself_out(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/users')->assertOk();
        $this->actingAs($admin)->put("/users/{$admin->id}", ['username' => 'admin', 'name' => 'Admin', 'role' => 'Secrétaire', 'is_active' => 1])
            ->assertSessionHasErrors('role');
        $this->assertSame('Administrateur', $admin->fresh()->role);
    }

    public function test_without_any_admin_role_every_user_keeps_admin_rights(): void
    {
        $sec = $this->secretary(); // older databases where roles were never set
        $this->actingAs($sec)->get('/users')->assertOk();
    }

    public function test_deactivated_user_is_logged_out(): void
    {
        $this->admin();
        $sec = $this->secretary();
        $sec->update(['is_active' => false]);
        $this->actingAs($sec)->get('/students')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'admin', 'password' => 'wrong']);
        }
        $this->post('/login', ['username' => 'admin', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_cancelling_a_partly_paid_invoice_turns_the_cash_into_credit(): void
    {
        $admin = $this->admin();
        $s = $this->student();
        $p = $this->invoice($s, 400);

        $this->actingAs($admin)->post("/payments/{$p->id}/encaisser", ['date' => '2026-12-02', 'montant' => 200]);
        $this->actingAs($admin)->post("/students/{$s->id}/payments/cancel", ['payment_ids' => [$p->id]]);

        $this->assertSame('Annulé', $p->fresh()->statut);
        $this->assertEquals(200.0, SessionBilling::availableCredit($s));
        $this->assertEquals(200.0, (float) PaymentTransaction::sum('montant')); // cash counted once only
    }

    public function test_paying_a_settled_invoice_records_nothing(): void
    {
        $admin = $this->admin();
        $p = $this->invoice($this->student(), 100, 100);
        $this->actingAs($admin)->post("/payments/{$p->id}/encaisser", ['date' => '2026-12-02', 'montant' => 50])
            ->assertSessionHasErrors('montant');
        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_paying_twice_never_exceeds_the_amount_due(): void
    {
        $admin = $this->admin();
        $p = $this->invoice($this->student(), 300);
        $this->actingAs($admin)->post("/payments/{$p->id}/encaisser", ['date' => '2026-12-02', 'montant' => 300]);
        $this->actingAs($admin)->post("/payments/{$p->id}/encaisser", ['date' => '2026-12-02', 'montant' => 300]);
        $this->assertEquals(300.0, (float) PaymentTransaction::sum('montant'));
        $this->assertEquals(300.0, (float) $p->fresh()->paye);
    }

    public function test_student_with_payments_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $s = $this->student();
        $p = $this->invoice($s, 300);
        $this->actingAs($admin)->post("/payments/{$p->id}/encaisser", ['date' => '2026-12-02', 'montant' => 100]);

        $this->actingAs($admin)->delete("/students/{$s->id}")->assertSessionHasErrors('error');
        $this->assertNotNull($s->fresh());

        $empty = Student::create(['nom' => 'Sans', 'prenom' => 'Paiement', 'statut' => 'Actif', 'matricule' => 'T-2']);
        $this->actingAs($admin)->delete("/students/{$empty->id}")->assertRedirect('/students');
        $this->assertNull($empty->fresh());
    }

    public function test_secretary_cannot_delete_students(): void
    {
        $this->admin();
        $s = $this->student();
        $this->actingAs($this->secretary())->delete("/students/{$s->id}")->assertForbidden();
    }

    public function test_svg_logo_is_rejected(): void
    {
        $admin = $this->admin();
        $svg = \Illuminate\Http\UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($admin)->post('/settings', ['nom_etablissement' => 'Sigma', 'logo' => $svg])->assertSessionHasErrors('logo');
    }
}
