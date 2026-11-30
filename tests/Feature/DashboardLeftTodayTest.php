<?php
namespace Tests\Feature;

use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardLeftTodayTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_who_left_today_is_not_counted(): void
    {
        Carbon::setTestNow('2026-11-30 15:00:00');
        $u = User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
        $m = Subject::create(['nom' => 'الرياضيات', 'code' => 'MATH', 'prix' => 150]);
        foreach (['Actif', 'Actif', 'Retiré'] as $i => $st) {
            $s = Student::create(['nom' => 'S'.$i, 'prenom' => 'P', 'statut' => $st, 'niveau_scolaire' => '1ère bac',
                'date_inscription' => '2026-11-19', 'retire_at' => $st === 'Retiré' ? '2026-11-30 14:00:00' : null]);
            $s->subjects()->sync([$m->id => ['prix' => 150]]);
        }
        $html = $this->actingAs($u)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/الرياضيات: <b class="num">2<\/b>/u', $html);
    }
}
