<?php
namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentRegistrationFormTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
    }

    private function klass(string $nom, Subject $sub, array $levels): SchoolClass
    {
        $c = SchoolClass::create(['nom' => $nom, 'date_debut' => '2026-09-01']);
        $c->setSubject($sub->id);
        $c->syncLevels($levels);
        return $c;
    }

    public function test_date_chosen_in_the_form_is_kept_for_student_billing_and_cash(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $m = Subject::create(['nom' => 'Maths', 'prix' => 150]);
        $c = $this->klass('Maths 1BAC', $m, ['1ère bac']);
        $this->actingAs($this->admin())->post(route('students.store'), [
            'nom' => 'X', 'prenom' => 'Y', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-12-15',
            'class_ids' => [$c->id], 'subjects' => [$m->id], 'subject_prix' => [$m->id => 150],
            'payment_statut' => 'Soldé', 'payment_paye' => 150,
        ])->assertRedirect();
        $s = Student::first();
        $this->assertSame('2026-12-15', $s->date_inscription->toDateString());
        $inv = Payment::where('type', 'Mensualité')->first();
        $this->assertSame('2026-12-15', $inv->details[0]['from']);           // billed from the 15th: half the month
        $this->assertSame(3, $inv->details[0]['periods']);   // 13-16 = half the month
        $this->assertSame(['2026-12-15'], PaymentTransaction::pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->all());
    }

    public function test_several_classes_as_checkboxes_with_levels_and_today_as_default_date(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $m = Subject::create(['nom' => 'Maths', 'prix' => 150]);
        $f = Subject::create(['nom' => 'Français', 'prix' => 100]);
        $c1 = $this->klass('Maths 1BAC', $m, ['1ère bac']);
        $c2 = $this->klass('Français lycée', $f, ['1ère bac', '2ème bac']);
        $c3 = $this->klass('Maths 3AC', $m, ['3ème année collège']);

        $html = $this->actingAs($this->admin())->get(route('students.create'))->assertOk()->getContent();
        $this->assertStringContainsString('value="2026-12-16"', $html);
        $this->assertStringContainsString("data-levels='".json_encode(['1ère bac'])."'", $html);
        $this->assertStringContainsString('class="class-check" name="class_ids[]" value="'.$c1->id.'"', $html);
        $this->assertStringContainsString('value="'.$c3->id.'"', $html);

        $this->post(route('students.store'), [
            'nom' => 'X', 'prenom' => 'Y', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-12-01',
            'class_ids' => [$c1->id, $c2->id], 'subjects' => [$m->id, $f->id], 'subject_prix' => [$m->id => 150, $f->id => 100],
        ])->assertRedirect();
        $s = Student::first();
        $this->assertEqualsCanonicalizing([$c1->id, $c2->id], $s->schoolClasses()->pluck('classes.id')->all());
        $this->assertEqualsWithDelta(250, Payment::where('type', 'Mensualité')->value('montant'), 0.01);
    }

    public function test_correcting_price_and_subjects_on_edit_updates_the_invoice(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $m = Subject::create(['nom' => 'Maths', 'prix' => 150]);
        $f = Subject::create(['nom' => 'Français', 'prix' => 150]);
        $c1 = $this->klass('Maths 1BAC', $m, ['1ère bac']);
        $c2 = $this->klass('Français 1BAC', $f, ['1ère bac']);
        // mistake at registration: one subject at 10 DH, paid 10
        $this->actingAs($this->admin())->post(route('students.store'), [
            'nom' => 'X', 'prenom' => 'Y', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-12-01',
            'class_ids' => [$c1->id], 'subjects' => [$m->id], 'subject_prix' => [$m->id => 10],
            'payment_statut' => 'Soldé', 'payment_paye' => 10,
        ])->assertRedirect();
        $s = Student::first();
        $this->assertEqualsWithDelta(10, Payment::where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->value('montant'), 0.01);

        // correction: two subjects at 150
        $this->put(route('students.update', $s), [
            'nom' => 'X', 'prenom' => 'Y', 'niveau_scolaire' => '1ère bac', 'date_inscription' => '2026-12-01',
            'class_ids_sync' => 1, 'class_ids' => [$c1->id, $c2->id],
            'subjects' => [$m->id, $f->id], 'subject_prix' => [$m->id => 150, $f->id => 150],
        ])->assertRedirect();
        $inv = Payment::where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->get();
        $this->assertCount(1, $inv);
        $this->assertEqualsWithDelta(300, $inv[0]->montant, 0.01);
        $this->assertEqualsWithDelta(10, $inv[0]->paye, 0.01);      // the 10 DH already paid is kept
        $this->assertSame('Partiel', $inv[0]->statut);
        $this->assertEqualsWithDelta(10, PaymentTransaction::sum('montant'), 0.01); // no cash invented
    }
}
