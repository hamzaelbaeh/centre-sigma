<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Student;
use App\Models\User;
use App\Services\SessionBilling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Payments page: every month of the student, paid one by one or all at once. */
class PaymentsByStudentTest extends TestCase
{
    use RefreshDatabase;

    private User $sec;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 10:00:00');
        User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $this->sec = User::create(['username' => 'sec', 'name' => 'S', 'password' => 'secret-pass', 'role' => 'Secrétaire', 'is_active' => true]);
        $this->actingAs($this->sec);
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    /** @param array<string, array{0:float,1:float}> $months periode => [due, paid] */
    private function student(string $nom, string $prenom, array $months): Student
    {
        $s = Student::create(['nom' => $nom, 'prenom' => $prenom, 'statut' => 'Actif', 'date_inscription' => '2026-10-01']);
        foreach ($months as $p => [$due, $paid]) {
            $inv = Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'periode' => $p, 'montant' => $due, 'paye' => $paid, 'statut' => 'Non payé']);
            $inv->refreshStatut();
        }
        return $s;
    }

    private function paid(Student $s): array
    {
        return Payment::where('student_id', $s->id)->orderBy('periode')->pluck('paye', 'periode')->map(fn ($v) => (float) $v)->all();
    }

    public function test_every_month_shows_and_the_month_is_only_a_filter(): void
    {
        $a = $this->student('Alami', 'Sara', ['2026-11' => [300, 225], '2026-12' => [300, 0]]);
        $b = $this->student('Berrada', 'Omar', ['2026-12' => [150, 150]]);
        Payment::create(['student_id' => $b->id, 'type' => 'Acompte', 'periode' => '2026-10', 'montant' => 8877, 'paye' => 8877, 'statut' => 'Soldé']);

        $this->get(route('payments.index'))->assertOk()->assertSeeInOrder(['Alami Sara', 'نونبر 2026', 'دجنبر 2026', 'Berrada Omar'])->assertSee('375')->assertDontSee('8877');
        $this->get(route('payments.index', ['periode' => '2026-11']))->assertOk()->assertSee('Alami Sara')->assertSee('نونبر 2026')->assertDontSee('<h3>دجنبر 2026', false)->assertDontSee('Berrada');
        $this->get(route('payments.index', ['q' => 'Alami Sara']))->assertOk()->assertSee('id="s-'.$a->id.'"', false)->assertDontSee('Berrada');
        $this->get(route('payments.index', ['q' => 'Sara Alami']))->assertSee('id="s-'.$a->id.'"', false);
        $this->get(route('payments.index', ['q' => 'personne']))->assertOk()->assertSee('ما كاين حتى');
    }

    public function test_one_amount_pays_every_open_month_the_oldest_first(): void
    {
        $s = $this->student('Alami', 'Sara', ['2026-10' => [75, 75], '2026-11' => [300, 225], '2026-12' => [300, 0]]);
        $this->from('/payments')->post(route('payments.encaisser_tout', $s), ['date' => '2026-12-29', 'montant' => 375, 'reste' => 375, 'liste' => 1])
            ->assertSessionHasNoErrors()->assertRedirect(url('/payments').'#s-'.$s->id);
        $this->assertSame(['2026-10' => 75.0, '2026-11' => 300.0, '2026-12' => 300.0], $this->paid($s));
        $this->assertSame([75.0, 300.0], PaymentTransaction::orderBy('id')->pluck('montant')->map(fn ($v) => (float) $v)->all());
        $this->assertSame([$this->sec->id], PaymentTransaction::pluck('user_id')->unique()->map(fn ($v) => (int) $v)->values()->all());
        $this->assertSame(3, Payment::where('student_id', $s->id)->where('statut', 'Soldé')->count());
    }

    public function test_a_smaller_amount_stops_at_the_month_it_reaches_and_a_double_click_records_once(): void
    {
        $s = $this->student('Alami', 'Sara', ['2026-11' => [300, 225], '2026-12' => [300, 0]]);
        $form = ['date' => '2026-12-29', 'montant' => 100, 'reste' => 375];
        $this->post(route('payments.encaisser_tout', $s), $form)->assertSessionHasNoErrors();
        $this->post(route('payments.encaisser_tout', $s), $form)->assertSessionHasErrors('montant');
        $this->assertSame(['2026-11' => 300.0, '2026-12' => 25.0], $this->paid($s));
        $this->assertSame(100.0, (float) PaymentTransaction::sum('montant'));
    }

    public function test_money_above_what_is_left_pays_the_other_months_then_becomes_credit(): void
    {
        $s = $this->student('Alami', 'Sara', ['2026-11' => [300, 225], '2026-12' => [300, 0]]);
        $dec = Payment::where('periode', '2026-12')->first();
        $form = ['date' => '2026-12-29', 'montant' => 400, 'reference' => 'R1'];
        $this->post(route('payments.encaisser', $dec), $form)->assertSessionHasNoErrors();
        $this->post(route('payments.encaisser', $dec), $form)->assertSessionHasErrors('montant');
        $this->assertSame([300.0, 75.0, 25.0], PaymentTransaction::orderBy('id')->pluck('montant')->map(fn ($v) => (float) $v)->all());
        $this->assertSame([$this->sec->id], PaymentTransaction::pluck('user_id')->unique()->map(fn ($v) => (int) $v)->values()->all());
        $this->assertSame(0, Payment::where('student_id', $s->id)->activeDue()->count());
        $this->assertSame(25.0, SessionBilling::availableCredit($s));
    }

    public function test_the_extra_of_one_month_or_of_everything_becomes_credit(): void
    {
        $a = $this->student('Alami', 'Sara', ['2026-12' => [130, 75]]);
        $this->post(route('payments.encaisser', $a->payments()->first()), ['date' => '2026-12-29', 'montant' => 75])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '20 درهم'));
        $this->assertSame(20.0, SessionBilling::availableCredit($a));

        $b = $this->student('Berrada', 'Omar', ['2026-11' => [300, 225], '2026-12' => [300, 0]]);
        $form = ['date' => '2026-12-29', 'montant' => 400, 'reste' => 375];
        $this->post(route('payments.encaisser_tout', $b), $form)->assertSessionHasNoErrors();
        $this->post(route('payments.encaisser_tout', $b), $form)->assertSessionHasErrors('montant');
        $this->assertSame(25.0, SessionBilling::availableCredit($b));
        $this->assertSame(475.0, (float) PaymentTransaction::sum('montant'));
        $this->get(route('payments.index'))->assertOk()->assertSee('رصيد زايد')->assertDontSee('max="', false);
    }

    public function test_cancelled_invoices_are_neither_shown_nor_paid(): void
    {
        $s = $this->student('Alami', 'Sara', ['2026-11' => [77, 0], '2026-12' => [150, 0]]);
        Payment::where('periode', '2026-11')->update(['statut' => 'Annulé']);
        $this->get(route('payments.index'))->assertDontSee('نونبر 2026');
        $this->post(route('payments.encaisser_tout', $s), ['date' => '2026-12-29', 'montant' => 150, 'reste' => 150])->assertSessionHasNoErrors();
        $this->assertSame(['2026-11' => 0.0, '2026-12' => 150.0], $this->paid($s));
    }

    public function test_the_level_filter_takes_one_level_or_a_whole_cycle(): void
    {
        $a = $this->student('Alami', 'Sara', ['2026-12' => [150, 0]]); $a->update(['niveau_scolaire' => '1ère année primaire']);
        $b = $this->student('Berrada', 'Omar', ['2026-12' => [150, 0]]); $b->update(['niveau_scolaire' => '5ème année primaire']);
        $c = $this->student('Chafi', 'Ali', ['2026-12' => [150, 0]]); $c->update(['niveau_scolaire' => '2ème bac']);
        $d = $this->student('Daoudi', 'Nora', ['2026-12' => [150, 0]]);
        $seen = function (?string $niveau) use ($a, $b, $c, $d) {
            $html = $this->get(route('payments.index', ['niveau' => $niveau]))->assertOk()->getContent();
            return collect(compact('a', 'b', 'c', 'd'))->filter(fn ($s) => str_contains($html, 'id="s-'.$s->id.'"'))->keys()->implode('');
        };
        $this->assertSame('a', $seen('1ère année primaire'));
        $this->assertSame('ab', $seen('Primaire'));
        $this->assertSame('c', $seen('Lycée'));
        $this->assertSame('d', $seen('-'));
        $this->assertSame('', $seen('Collège'));
        $this->assertSame('abcd', $seen(null));
        $this->assertSame('abcd', $seen('nimporte'));
        $csv = $this->actingAs(User::where('username', 'adm')->first())->get(route('payments.export', ['niveau' => '2ème bac']))->streamedContent();
        $this->assertStringContainsString('Chafi', $csv);
        $this->assertStringNotContainsString('Alami', $csv);
    }

    public function test_a_teacher_cannot_record_and_the_export_follows_the_page(): void
    {
        $s = $this->student('Alami', 'Sara', ['2026-11' => [300, 0], '2026-12' => [150, 0]]);
        $csv = $this->actingAs(User::where('username', 'adm')->first())->get(route('payments.export', ['periode' => '', 'q' => 'Alami Sara']))->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-11', $csv);
        $this->assertStringContainsString('2026-12', $csv);
        $t = User::create(['username' => 't', 'name' => 'T', 'password' => 'secret-pass', 'role' => 'Enseignant', 'is_active' => true]);
        $this->actingAs($t)->post(route('payments.encaisser_tout', $s), ['date' => '2026-12-29', 'montant' => 450, 'reste' => 450])->assertForbidden();
        $this->assertSame(0, PaymentTransaction::count());
    }
}
