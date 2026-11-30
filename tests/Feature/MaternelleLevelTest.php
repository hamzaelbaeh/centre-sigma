<?php
namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaternelleLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_maternelle_level_can_be_used_and_pages_render(): void
    {
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $this->assertContains('Maternelle', Student::NIVEAUX_SCOLAIRES);
        $s = Student::create(['nom' => 'R', 'prenom' => 'S', 'statut' => 'Actif', 'niveau_scolaire' => 'Maternelle', 'date_inscription' => '2026-11-25']);
        $this->actingAs($u);
        $this->get(route('students.create'))->assertOk()->assertSee('Maternelle', false);
        $this->get(route('students.edit', $s))->assertOk();
        $this->get(route('classes.create'))->assertOk()->assertSee('Maternelle', false);
        $q = \App\Models\Subject::create(['nom' => 'القرآن الكريم', 'code' => 'CORAN', 'prix' => 70]);
        $s->subjects()->sync([$q->id => ['prix' => 70]]);
        $this->get(route('dashboard'))->assertOk()->assertSee('الروض')->assertSee('القرآن');
    }
}
