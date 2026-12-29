<?php
namespace Tests\Feature;

use App\Models\CashMove;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\CashFix;
use App\Services\InvoiceImage;
use App\Services\PeriodBilling;
use App\Services\SessionBilling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One page per student for everything done with their money, and the drawer of each user. */
class StudentAccountPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $sec;
    private Subject $math;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 10:00:00');
        $this->admin = User::create(['username' => 'adm', 'name' => 'المدير', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $this->sec = User::create(['username' => 'sec', 'name' => 'الكاتبة', 'password' => 'secret-pass', 'role' => 'Secrétaire', 'is_active' => true]);
        $this->math = Subject::create(['nom' => 'الرياضيات', 'prix' => 130]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function student(string $from = '2026-12-23'): Student
    {
        $c = SchoolClass::firstOrCreate(['nom' => 'الرياضيات إعدادي'], ['date_debut' => '2026-10-01']);
        $c->subjects()->syncWithoutDetaching([$this->math->id]);
        $s = Student::create(['nom' => 'Alami', 'prenom' => 'Sara', 'statut' => 'Actif', 'date_inscription' => $from, 'class_id' => $c->id]);
        $s->subjects()->attach($this->math->id, ['prix' => 130]);
        $s->schoolClasses()->attach($c->id);
        return $s->fresh();
    }

    private function cash(?User $u = null): float { return round((float) PaymentTransaction::when($u, fn ($q) => $q->where('user_id', $u->id))->sum('montant'), 2); }

    public function test_month_let_off_by_hand_turns_what_was_paid_into_credit(): void
    {
        $s = $this->student();
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $this->post(route('payments.encaisser', $inv), ['date' => '2026-12-29', 'montant' => $inv->montant, 'recu_par' => $this->sec->id])->assertSessionHasNoErrors();
        $this->post(route('students.advance', $s), ['date' => '2026-12-29', 'montant' => 260 - $inv->montant, 'recu_par' => $this->sec->id])->assertSessionHasNoErrors();
        $this->assertSame(260.0, $this->cash($this->sec));

        $lines = ['lines' => [['subject_id' => $this->math->id, 'start_on' => '2026-12-23', 'stop_on' => null, 'prix' => 130, 'skip' => true]]];
        $credit = $this->postJson(route('students.months.preview', [$s, '2026-12']), $lines)->assertOk()->json('credit');
        $this->postJson(route('students.months.store', [$s, '2026-12']), $lines)->assertOk();
        $this->assertEqualsWithDelta(260, $credit['after'], 0.01);
        $this->assertEqualsWithDelta(260, SessionBilling::availableCredit($s), 0.01);
        $this->assertSame(260.0, $this->cash());

        // no invoice left, but credit: still on the payments page
        $this->get(route('payments.index'))->assertOk()->assertSee('id="s-'.$s->id.'"', false)->assertSee('رصيد زايد');
        $this->get(route('payments.student', $s))->assertOk()->assertSee('260');

        Carbon::setTestNow('2027-01-02 10:00:00');
        $jan = PeriodBilling::createInvoice($s->fresh(), '2027-01');
        $this->assertEqualsWithDelta(0, $jan->restant, 0.01);
        $this->assertEqualsWithDelta(130, SessionBilling::availableCredit($s), 0.01);
    }

    public function test_preview_of_credit_is_what_saving_gives(): void
    {
        $s = $this->student('2026-11-01');
        foreach (['2026-11', '2026-12'] as $p) {
            $inv = PeriodBilling::createInvoice($s, $p);
            $this->post(route('payments.encaisser', $inv), ['date' => '2026-12-01', 'montant' => 100]);
        }
        $lines = ['lines' => [['subject_id' => $this->math->id, 'start_on' => '2026-11-01', 'stop_on' => null, 'prix' => 60, 'skip' => false]]];
        $credit = $this->postJson(route('students.months.preview', [$s, '2026-11']), $lines)->assertOk()->json('credit');
        $this->postJson(route('students.months.store', [$s, '2026-11']), $lines)->assertOk();
        $this->assertEqualsWithDelta(SessionBilling::availableCredit($s), $credit['after'], 0.01);
    }

    public function test_only_an_admin_names_the_receiver(): void
    {
        $s = $this->student('2026-11-01');
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $teacher = User::create(['username' => 't', 'name' => 'T', 'password' => 'secret-pass', 'role' => 'Enseignant', 'is_active' => true]);
        $this->post(route('payments.encaisser', $inv), ['date' => '2026-12-29', 'montant' => 10, 'recu_par' => $teacher->id])->assertSessionHasErrors('recu_par');
        $this->actingAs($this->sec)->post(route('payments.encaisser_tout', $s), ['date' => '2026-12-29', 'montant' => 30, 'reste' => 130, 'recu_par' => $this->admin->id])->assertSessionHasNoErrors();
        $this->assertSame(30.0, $this->cash($this->sec));
        $this->get(route('payments.student', $s))->assertOk()->assertDontSee('name="recu_par"', false)->assertDontSee('المبلغ الصحيح');
        $this->post(route('payments.lines.fix', PaymentTransaction::first()), ['montant' => 1, 'raison' => 'x'])->assertForbidden();
        $this->post(route('cash.moves.store'), ['user_id' => $this->sec->id, 'kind' => 'count', 'montant' => 1, 'date' => '2026-12-29'])->assertForbidden();
    }

    public function test_wrong_amount_and_wrong_receiver_are_fixed_and_can_be_fixed_again(): void
    {
        $s = $this->student('2026-11-01');
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $this->post(route('payments.encaisser', $inv), ['date' => '2026-12-10', 'montant' => 130]);
        $t = PaymentTransaction::first();
        $fix = fn ($m, $u) => $this->post(route('payments.lines.fix', $t), ['montant' => $m, 'recu_par' => $u->id, 'raison' => 'غلط']);

        $fix(100, $this->sec)->assertSessionHasNoErrors();
        $this->assertSame([0.0, 100.0, 100.0, 'Partiel'], [$this->cash($this->admin), $this->cash($this->sec), (float) $inv->fresh()->paye, $inv->fresh()->statut]);
        $fix(130, $this->admin)->assertSessionHasNoErrors();
        $this->assertSame([130.0, 0.0, 'Soldé'], [$this->cash($this->admin), $this->cash($this->sec), $inv->fresh()->statut]);
        $fix(130, $this->admin)->assertSessionHasErrors('montant');
        $fix(120, $this->sec);
        $this->post(route('payments.lines.fix', $t), ['montant' => 110, 'recu_par' => '', 'raison' => 'غلط'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 110.0], [$this->cash($this->admin), $this->cash($this->sec)]);   // stays with who had it
        $fix(130, $this->admin)->assertSessionHasNoErrors();
        $fix(140, $this->admin)->assertSessionHasErrors('montant');
        $this->assertSame(130.0, $this->cash());
        $this->assertSame('130.00', $t->fresh()->montant);
        $this->assertTrue(PaymentTransaction::get()->every(fn ($x) => $x->date->toDateString() === '2026-12-10'));
        $l = CashFix::lines($s->id);
        $this->assertCount(1, $l);
        $this->assertSame([130.0, $this->admin->id], [$l[0]['montant'], $l[0]['user']->id]);
    }

    public function test_fixing_an_advance_already_used_leaves_the_month_unpaid(): void
    {
        $s = $this->student('2026-11-01');
        PeriodBilling::recordAdvance($s, 200, 'Espèces', '2026-12-01');
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $this->assertEqualsWithDelta(70, SessionBilling::availableCredit($s), 0.01);
        $this->post(route('payments.lines.fix', PaymentTransaction::first()), ['montant' => 100, 'raison' => 'غلط'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(30, $inv->fresh()->restant, 0.01);
        $this->assertEqualsWithDelta(0, SessionBilling::availableCredit($s), 0.01);
    }

    public function test_fixing_money_of_a_cancelled_invoice_moves_its_credit(): void
    {
        $s = $this->student('2026-11-01');
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $this->post(route('payments.encaisser', $inv), ['date' => '2026-12-10', 'montant' => 100]);
        $this->post(route('students.payments.cancel', $s), ['payment_ids' => [$inv->id]])->assertSessionHasNoErrors();
        $this->post(route('payments.lines.fix', PaymentTransaction::first()), ['montant' => 40, 'raison' => 'غلط'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(40, SessionBilling::availableCredit($s), 0.01);
        $this->assertSame(40.0, $this->cash());
    }

    public function test_stop_a_student_who_never_came_and_cancel_what_is_owed(): void
    {
        $s = $this->student('2026-11-01');
        foreach (['2026-11', '2026-12'] as $p) PeriodBilling::createInvoice($s, $p);
        $this->post(route('students.withdraw', $s))->assertSessionHasNoErrors();
        $this->assertSame(2, Payment::activeDue()->count());          // the invoices stay unless asked
        $this->post(route('students.withdraw', $s), ['annuler' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, Payment::activeDue()->count());
        $this->assertSame('Retiré', $s->fresh()->statut);
    }

    public function test_drawer_counts_from_the_last_hand_count(): void
    {
        $s = $this->student('2026-11-01');
        $pay = fn ($v, $d, $mode = 'Espèces') => PeriodBilling::recordAdvance($s, $v, $mode, $d, userId: $this->sec->id);
        $this->assertNull(CashMove::balance($this->sec->id));
        $pay(500, '2026-12-28');
        $this->post(route('cash.moves.store'), ['user_id' => $this->sec->id, 'kind' => 'count', 'montant' => 1893, 'date' => '2026-12-28'])->assertSessionHasNoErrors();
        $pay(801.66, '2026-12-29'); $pay(50, '2026-12-29', 'Virement');
        $this->assertSame(2694.66, CashMove::balance($this->sec->id)['total']);
        $this->post(route('cash.moves.store'), ['user_id' => $this->sec->id, 'kind' => 'out', 'montant' => 94.66, 'date' => '2026-12-29']);
        $this->assertSame(2600.0, CashMove::balance($this->sec->id)['total']);
        $this->get(route('cash.index', ['user' => $this->sec->id]))->assertOk()->assertSee('2.600,00');

        // counted during the day: only what comes later is added
        Carbon::setTestNow('2026-12-29 15:00:00');
        $this->post(route('cash.moves.store'), ['user_id' => $this->sec->id, 'kind' => 'count', 'montant' => 2590, 'date' => '2026-12-29']);
        Carbon::setTestNow('2026-12-29 16:00:00');
        $pay(10, '2026-12-29');
        $this->assertSame(2600.0, CashMove::balance($this->sec->id)['total']);
        $this->delete(route('cash.moves.destroy', CashMove::latest('id')->first()))->assertSessionHasNoErrors();
        $this->assertSame(2610.0, CashMove::balance($this->sec->id)['total']);
    }

    public function test_invoice_picture_lists_subjects_and_notes(): void
    {
        $s = $this->student();
        $inv = PeriodBilling::createInvoice($s, '2026-12');
        $m = InvoiceImage::data($s)['months'][0];
        $this->assertSame(['دجنبر 2026', 'الرياضيات', 'ابتداء من 23 دجنبر'], [$m['label'], $m['rows'][0]['name'], $m['rows'][0]['note']]);
        $inv->update(['montant' => 100]);
        $this->assertSame('واجب الشهر', InvoiceImage::data($s)['months'][0]['rows'][0]['name']);
    }
}
