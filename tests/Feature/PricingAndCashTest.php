<?php
namespace Tests\Feature;

use App\Models\ParentGuardian;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\PeriodBilling;
use App\Services\PricingRules;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingAndCashTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $u): User
    {
        return User::create(['username' => $u, 'name' => $u, 'password' => 'secret-pass', 'role' => $role, 'is_active' => true]);
    }

    private function klass(string $nom, Subject $sub, array $levels): SchoolClass
    {
        $c = SchoolClass::create(['nom' => $nom, 'date_debut' => '2026-09-01']);
        $c->setSubject($sub->id);
        $c->syncLevels($levels);
        return $c;
    }

    private function student(string $nom, string $niveau, array $subjects, ?ParentGuardian $parent = null): Student
    {
        $s = Student::create(['nom' => $nom, 'prenom' => 'X', 'niveau_scolaire' => $niveau, 'statut' => 'Actif', 'date_inscription' => '2026-11-01']);
        $s->subjects()->attach($subjects);
        if ($parent) $s->parents()->attach($parent->id);
        return $s;
    }

    public function test_price_rule_by_level_subjects_and_siblings(): void
    {
        $this->assertSame(150.0, PricingRules::price('3ème année primaire', 1, false));
        $this->assertSame(100.0, PricingRules::price('3ème année primaire', 2, false));
        $this->assertSame(100.0, PricingRules::price('3ème année primaire', 1, true));
        $this->assertSame(150.0, PricingRules::price('1ère année collège', 1, false));
        $this->assertSame(130.0, PricingRules::price('2ème année collège', 3, false));
        $this->assertSame(130.0, PricingRules::price('3ème année collège', 1, true));
        $this->assertNull(PricingRules::price('2ème bac', 2, false));
    }

    public function test_parent_search_lists_brothers_and_sisters_with_their_subjects(): void
    {
        $f = Subject::create(['nom' => 'Français', 'prix' => 150]);
        $t = Subject::create(['nom' => 'Tutorat', 'prix' => 150]);
        $p = ParentGuardian::create(['nom' => 'Zidani', 'telephone' => '0611111111']);
        $this->student('Zidani', '1ère année primaire', [$f->id => ['prix' => 100], $t->id => ['prix' => 100]], $p);
        $gone = $this->student('Zidani2', '5ème année primaire', [$f->id => ['prix' => 100]], $p);
        $gone->update(['statut' => 'Suspendu']);

        $json = $this->actingAs($this->user('Administrateur', 'adm'))->getJson(route('parents.search', ['q' => 'Zidani']))->assertOk()->json();
        $this->assertCount(1, $json[0]['siblings']);                     // suspended children are not counted
        $this->assertSame(2, $json[0]['siblings'][0]['subjects']);
        $html = $this->get(route('students.create'))->assertOk()->getContent();
        $this->assertStringContainsString('id="pricing-data"', $html);
    }

    public function test_adding_a_student_to_a_class_gives_the_subject_and_bills_the_month(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $f = Subject::create(['nom' => 'Français', 'prix' => 150]);
        $t = Subject::create(['nom' => 'Tutorat', 'prix' => 150]);
        $cf = $this->klass('Français 123', $f, ['3ème année primaire']);
        $ct = $this->klass('Tutorat 123', $t, ['3ème année primaire']);
        $s = $this->student('Amal', '3ème année primaire', [$f->id => ['prix' => 150]]);
        $s->schoolClasses()->attach($cf->id);
        PeriodBilling::createInvoice($s->fresh(), '2026-12');
        $this->assertEqualsWithDelta(150, Payment::where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->value('montant'), 0.01);

        $this->actingAs($this->user('Secrétaire', 'hanane'))
            ->post(route('classes.students.sync', $ct), ['students' => [$s->id]])->assertRedirect();

        $s->refresh()->load('subjects');
        $this->assertEqualsCanonicalizing([100.0, 100.0], $s->subjects->pluck('pivot.prix')->map(fn ($p) => (float) $p)->all());
        $this->assertEqualsWithDelta(200, Payment::where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->value('montant'), 0.01);
    }

    public function test_secretary_sees_only_her_own_cash_and_no_totals(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        $admin = $this->user('Administrateur', 'adm');
        $sec = $this->user('Secrétaire', 'hanane');
        $f = Subject::create(['nom' => 'Français', 'prix' => 150]);
        $s = $this->student('Nour', '3ème année primaire', [$f->id => ['prix' => 150]]);
        $c = $this->klass('Français 123', $f, ['3ème année primaire']);
        $s->schoolClasses()->attach($c->id);
        $inv = PeriodBilling::createInvoice($s->fresh(), '2026-12');

        $this->actingAs($admin)->post(route('payments.encaisser', $inv), ['date' => '2026-12-10', 'montant' => 50])->assertRedirect();
        $this->actingAs($sec)->post(route('payments.encaisser', $inv), ['date' => '2026-12-10', 'montant' => 70])->assertRedirect();
        $this->assertSame([$admin->id, $sec->id], PaymentTransaction::orderBy('id')->pluck('user_id')->map(fn ($v) => (int) $v)->all());

        $this->actingAs($sec)->get(route('dashboard'))->assertRedirect(route('cash.index'));
        $this->get(route('payments.stats'))->assertForbidden();
        $this->get(route('reports.index'))->assertForbidden();
        $this->get(route('payments.export'))->assertForbidden();
        $page = $this->get(route('cash.index', ['user' => $admin->id]))->assertOk()->getContent();
        $this->assertStringContainsString('70,00', $page);                // her own 70
        $this->assertStringNotContainsString('50,00', $page);             // never the admin's cash, even when asked
        $pay = $this->get(route('payments.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString(__('Total encaissé'), $pay);
        $this->assertStringContainsString('فات اليوم 7', $pay);

        $this->actingAs($admin)->get(route('cash.index', ['user' => $sec->id]))->assertOk()->assertSee('70,00');
    }

    public function test_admin_corrects_a_wrong_paid_amount_with_a_correction_line(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        $admin = $this->user('Administrateur', 'adm');
        $f = Subject::create(['nom' => 'Français', 'prix' => 150]);
        $s = $this->student('Rim', '5ème année primaire', [$f->id => ['prix' => 100]]);
        $c = $this->klass('Français 456', $f, ['5ème année primaire']);
        $s->schoolClasses()->attach($c->id);
        $inv = PeriodBilling::createInvoice($s->fresh(), '2026-12');
        PaymentTransaction::create(['payment_id' => $inv->id, 'date' => '2026-12-03', 'montant' => 100, 'mode' => 'Espèces']);
        $inv->update(['paye' => 100]); $inv->refreshStatut();

        $this->actingAs($this->user('Secrétaire', 'hanane'))
            ->post(route('students.payments.correct', $s), ['payment_id' => $inv->id, 'paye' => 10, 'raison' => 'x'])->assertForbidden();
        $this->actingAs($admin)
            ->post(route('students.payments.correct', $s), ['payment_id' => $inv->id, 'paye' => 10, 'raison' => 'غلط'])->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertEqualsWithDelta(10, $inv->paye, 0.01);
        $this->assertSame('Partiel', $inv->statut);
        $this->assertEqualsWithDelta(10, PaymentTransaction::where('payment_id', $inv->id)->sum('montant'), 0.01);
        $this->assertSame(2, PaymentTransaction::where('payment_id', $inv->id)->count());   // old line kept
    }

    public function test_admin_removes_credit_recorded_by_mistake(): void
    {
        $admin = $this->user('Administrateur', 'adm');
        $s = $this->student('Safa', '1ère année primaire', []);
        PeriodBilling::recordAdvance($s, 150, 'Espèces', '2026-11-01');
        PeriodBilling::recordAdvance($s, 100, 'Espèces', '2026-12-17');
        $this->assertEqualsWithDelta(250, \App\Services\SessionBilling::availableCredit($s), 0.01);

        $this->actingAs($this->user('Secrétaire', 'hanane'))
            ->post(route('students.credit.remove', $s), ['montant' => 50, 'raison' => 'x'])->assertForbidden();
        $this->actingAs($admin)->post(route('students.credit.remove', $s), ['montant' => 300, 'raison' => 'x'])->assertSessionHasErrors('montant');
        $this->post(route('students.credit.remove', $s), ['montant' => 120, 'raison' => 'غلط'])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(130, \App\Services\SessionBilling::availableCredit($s), 0.01);
        $this->assertEqualsWithDelta(130, PaymentTransaction::sum('montant'), 0.01);       // the cash follows
        $this->assertSame(4, PaymentTransaction::count());                                    // old lines kept
    }

    public function test_removing_credit_left_on_an_invoice_that_was_overpaid(): void
    {
        Carbon::setTestNow('2026-11-18 10:00:00');
        $admin = $this->user('Administrateur', 'adm');
        $f = Subject::create(['nom' => 'Français', 'prix' => 150]);
        $s = $this->student('Ziad', '1ère année primaire', [$f->id => ['prix' => 200]]);
        $s->update(['date_inscription' => '2026-11-17']);
        $c = $this->klass('Français 123', $f, ['1ère année primaire']);
        $s->schoolClasses()->attach($c->id);
        $inv = PeriodBilling::createInvoice($s->fresh(), '2026-11', 200);            // 3 periods = 100, 200 paid at registration
        $this->actingAs($admin);
        $this->assertEqualsWithDelta(100, \App\Services\SessionBilling::availableCredit($s), 0.01);

        $this->post(route('students.credit.remove', $s), ['montant' => 100, 'raison' => 'x'])->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertEqualsWithDelta(0, \App\Services\SessionBilling::availableCredit($s), 0.01);
        $this->assertEqualsWithDelta(100, $inv->paye, 0.01);                                 // November stays paid
        $this->assertSame('Soldé', $inv->statut);
        $this->assertEqualsWithDelta(100, PaymentTransaction::sum('montant'), 0.01);
    }
}
