<?php
namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentFicheReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_fiche_has_no_forms_and_edit_page_has_the_actions(): void
    {
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $s = Student::create(['nom' => 'R', 'prenom' => 'O', 'statut' => 'Actif', 'date_inscription' => '2026-11-01']);
        $show = $this->actingAs($u)->get(route('students.show', $s))->assertOk()->getContent();
        $main = substr($show, strpos($show, '<h1>'));
        $this->assertStringNotContainsString('method="POST"', $main);   // the Fiche only has the month cards to edit (the logout form is in the header)
        $edit = $this->get(route('students.edit', $s))->assertOk();
        foreach (['students.statut', 'students.rebill', 'students.discounts.store', 'students.advance'] as $r) {
            $edit->assertSee(route($r, $s), false);
        }
    }
}
