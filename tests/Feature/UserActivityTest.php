<?php
namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\PeriodBilling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserActivityTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $u): User
    {
        return User::create(['username' => $u, 'name' => $u, 'password' => 'secret-pass', 'role' => $role, 'is_active' => true]);
    }

    private function invoiceFor(string $nom): \App\Models\Payment
    {
        $f = Subject::firstOrCreate(['nom' => 'Français'], ['prix' => 150]);
        $c = SchoolClass::firstOrCreate(['nom' => 'Français 123'], ['date_debut' => '2026-09-01']);
        $c->setSubject($f->id);
        $c->syncLevels(['3ème année primaire']);
        $s = Student::create(['nom' => $nom, 'prenom' => 'X', 'niveau_scolaire' => '3ème année primaire', 'statut' => 'Actif', 'date_inscription' => '2026-11-01']);
        $s->subjects()->attach([$f->id => ['prix' => 150]]);
        $s->schoolClasses()->attach($c->id);
        return PeriodBilling::createInvoice($s->fresh(), '2026-12');
    }

    public function test_changes_are_logged_with_the_user_and_shown_to_admins_only(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        $admin = $this->user('Administrateur', 'adm');
        $sec = $this->user('Secrétaire', 'hanane');

        $inv = $this->invoiceFor('Nour');
        $this->assertSame(0, ActivityLog::count()); // nobody logged in: not logged

        $this->actingAs($sec)->post(route('payments.encaisser', $inv), ['date' => '2026-12-23', 'montant' => 70])->assertRedirect();
        $student = $inv->student;
        $this->actingAs($sec)->post(route('students.statut', $student), ['statut' => 'Suspendu temporairement']);

        $tx = ActivityLog::where('subject_type', 'PaymentTransaction')->where('action', 'created')->first();
        $this->assertNotNull($tx);
        $this->assertSame($sec->id, (int) $tx->user_id);
        $this->assertStringContainsString('Nour', $tx->label);

        $st = ActivityLog::where('subject_type', 'Student')->where('action', 'updated')->first();
        $this->assertNotNull($st);
        $this->assertSame(['Actif', 'Suspendu temporairement'], $st->changes['statut']);

        $this->actingAs($sec)->get(route('activity.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('activity.index'))->assertOk()
            ->assertSee('حركات المستخدمين')->assertSee('hanane')->assertSee('Suspendu temporairement');
        $this->actingAs($admin)->get(route('activity.index', ['user' => $admin->id]))->assertOk()->assertDontSee('Suspendu temporairement');
    }

    public function test_passwords_are_never_logged_and_logins_are(): void
    {
        $admin = $this->user('Administrateur', 'adm');
        $this->post('/login', ['username' => 'adm', 'password' => 'wrong-pass']);
        $this->post('/login', ['username' => 'adm', 'password' => 'secret-pass']);
        $this->assertTrue(ActivityLog::where('action', 'login_failed')->where('label', 'adm')->exists());
        $this->assertTrue(ActivityLog::where('action', 'login')->where('user_id', $admin->id)->exists());

        $other = $this->user('Secrétaire', 'sec2');
        $this->actingAs($admin)->put(route('users.update', $other), ['username' => 'sec2', 'name' => 'Sec Two', 'role' => 'Secrétaire', 'is_active' => 1, 'password' => 'new-secret-pass', 'password_confirmation' => 'new-secret-pass']);
        foreach (ActivityLog::all() as $l) {
            $this->assertStringNotContainsString('secret-pass', json_encode($l->changes));
            $this->assertArrayNotHasKey('password', (array) $l->changes);
        }
    }

    public function test_cash_page_totals_per_student_and_per_user(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        $admin = $this->user('Administrateur', 'adm');
        $sec = $this->user('Secrétaire', 'hanane');
        $a = $this->invoiceFor('Amine');
        $b = $this->invoiceFor('Badr');

        $this->actingAs($sec)->post(route('payments.encaisser', $a), ['date' => '2026-12-20', 'montant' => 40]);
        $this->actingAs($sec)->post(route('payments.encaisser', $a), ['date' => '2026-12-22', 'montant' => 30]);
        $this->actingAs($sec)->post(route('payments.encaisser', $b), ['date' => '2026-12-22', 'montant' => 100]);
        $this->actingAs($admin)->post(route('payments.encaisser', $b), ['date' => '2026-12-22', 'montant' => 25]);

        // the secretary: her own cash, per student, no other user's totals
        $page = $this->actingAs($sec)->get(route('cash.index'))->assertOk()->getContent();
        $this->assertStringContainsString('حسب التلميذ', $page);
        $this->assertStringContainsString('70,00', $page);   // Amine 40 + 30
        $this->assertStringContainsString('170,00', $page);  // her period total
        $this->assertStringNotContainsString('شحال قبض كل مستخدم', $page);

        // the admin: every user's total over the period
        $this->actingAs($admin)->get(route('cash.index', ['user' => $sec->id, 'du' => '2026-12-01', 'au' => '2026-12-31']))->assertOk()
            ->assertSee('شحال قبض كل مستخدم')->assertSee('170,00')->assertSee('25,00');

        // a period that excludes the 20th drops Amine's first 40
        $this->actingAs($sec)->get(route('cash.index', ['du' => '2026-12-21', 'au' => '2026-12-31']))->assertOk()->assertSee('130,00');
    }
}
