<?php
namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ParentGuardian;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function base(bool $withPhone = true): array
    {
        Carbon::setTestNow('2026-12-04 10:00:00');
        Setting::current()->update(['nom_etablissement' => 'Sigma Académie']);
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $s = Student::create(['nom' => 'Alaoui', 'prenom' => 'Sara', 'statut' => 'Actif', 'date_inscription' => '2026-11-01']);
        if ($withPhone) {
            $p = ParentGuardian::create(['nom' => 'Alaoui', 'prenom' => 'Ahmed', 'telephone' => '06 12 34 56 78']);
            $s->parents()->attach($p->id);
        }
        Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'periode' => '2026-11', 'montant' => 300, 'paye' => 100, 'statut' => 'Partiel']);
        Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'periode' => '2026-12', 'montant' => 300, 'paye' => 0, 'statut' => 'Impayé']);
        Payment::create(['student_id' => $s->id, 'type' => 'Mensualité', 'periode' => '2027-01', 'montant' => 300, 'paye' => 0, 'statut' => 'Impayé']); // advance month: not reminded
        return [$u, $s->fresh()];
    }

    public function test_unpaid_reminder_opens_whatsapp_with_darija_text_and_is_logged(): void
    {
        [$u, $s] = $this->base();
        $r = $this->actingAs($u)->get(route('whatsapp.unpaid', [$s, 'ar']));
        $url = $r->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/212612345678?text=', $url);
        $text = rawurldecode(substr($url, strpos($url, '=') + 1));
        $this->assertStringContainsString('Sigma Académie', $text);
        $this->assertStringContainsString('Alaoui Sara', $text);
        $this->assertStringContainsString('نونبر 2026 و دجنبر 2026', $text);
        $this->assertStringContainsString('500 درهم', $text);
        $this->assertStringNotContainsString('2027', $text);
        // the Fiche now shows the buttons and the date of the last reminder
        $this->get(route('students.show', $s))->assertOk()
            ->assertSee(route('whatsapp.unpaid', [$s, 'fr']), false)->assertSee('04/12');
    }

    public function test_french_text_and_custom_template_from_settings(): void
    {
        [$u, $s] = $this->base();
        $this->actingAs($u)->post(route('settings.whatsapp'), ['unpaid_fr' => 'Rappel {eleve} : {montant} DH ({mois})', 'unpaid_ar' => ''])
            ->assertSessionHasNoErrors();
        $url = $this->get(route('whatsapp.unpaid', [$s, 'fr']))->headers->get('Location');
        $this->assertSame('Rappel Alaoui Sara : 500 DH (novembre 2026 et décembre 2026)', rawurldecode(substr($url, strpos($url, '=') + 1)));
        // empty Darija text keeps the default one
        $this->get(route('settings.index'))->assertOk()->assertSee('كنفكروكم');
    }

    public function test_absence_notice_from_attendance_pages(): void
    {
        [$u, $s] = $this->base();
        $math = Subject::create(['nom' => 'Maths', 'prix' => 150]);
        $c = SchoolClass::create(['nom' => '2BAC']);
        $s->update(['class_id' => $c->id]);
        $a = Attendance::create(['student_id' => $s->id, 'class_id' => $c->id, 'subject_id' => $math->id, 'date' => '2026-12-03', 'status' => 'absent']);
        $this->actingAs($u)->get(route('attendance.absences'))->assertOk()->assertSee(route('whatsapp.absence', [$a, 'ar']), false);
        $this->get(route('attendance.index', ['class_id' => $c->id, 'date' => '2026-12-03', 'subject_id' => $math->id]))
            ->assertOk()->assertSee(route('whatsapp.absence', [$a, 'fr']), false);
        $url = $this->get(route('whatsapp.absence', [$a, 'fr']))->headers->get('Location');
        $text = rawurldecode(substr($url, strpos($url, '=') + 1));
        $this->assertStringContainsString("l'absence de Alaoui Sara le 03/12/2026 au cours de Maths", $text);
        $this->get(route('attendance.absences'))->assertSee('04/12');
    }

    public function test_no_phone_means_no_button_and_no_link(): void
    {
        [$u, $s] = $this->base(false);
        $this->actingAs($u)->get(route('students.show', $s))->assertOk()
            ->assertDontSee(route('whatsapp.unpaid', [$s, 'ar']), false);
        $this->from(route('students.show', $s))->get(route('whatsapp.unpaid', [$s, 'ar']))
            ->assertRedirect(route('students.show', $s))->assertSessionHas('error');
    }

    public function test_pages_with_buttons_render(): void
    {
        [$u] = $this->base();
        $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee('واتساب · دارجة');
        $this->get(route('payments.impayes'))->assertOk()->assertSee('واتساب · فرنسية');
    }
}
