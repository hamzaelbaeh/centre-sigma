<?php

namespace Tests\Feature;

use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TimetableSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimetableRoomsTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::create(['username' => 'adm', 'name' => 'A', 'password' => 'secret-pass', 'role' => 'Administrateur', 'is_active' => true]);
    }

    private function slot(array $over = []): array
    {
        $class = SchoolClass::create(['nom' => 'الفيزياء إعدادي']);
        return array_merge(['class_id' => $class->id, 'jour' => 'Mardi', 'debut' => '18:30', 'fin' => '20:00', 'salle' => 'القاعة 3'], $over);
    }

    public function test_room_view_shows_evening_and_sunday_slots_by_room(): void
    {
        $u = $this->user();
        $t = Teacher::create(['nom' => 'عبد العالي', 'prenom' => 'ع', 'statut' => 'Actif', 'mode_paiement' => 'Mensuel', 'valeur_dh' => 0]);
        $this->actingAs($u)->post(route('timetable.store'), $this->slot(['teacher_id' => $t->id]))->assertSessionHas('success');
        $c2 = SchoolClass::create(['nom' => 'الثانية باك رياضيات']);
        $this->actingAs($u)->post(route('timetable.store'), ['class_id' => $c2->id, 'jour' => 'Dimanche', 'debut' => '16:00', 'fin' => '19:00', 'salle' => 'القاعة 1'])->assertSessionHas('success');

        $this->actingAs($u)->get(route('timetable.index', ['vue' => 'salle']))
            ->assertOk()
            ->assertSee('القاعة 3')->assertSee('القاعة 1')
            ->assertSee('الفيزياء إعدادي')->assertSee('الثانية باك رياضيات')
            ->assertSee('18:30 - 20:00')->assertSee('16:00 - 19:00');
    }

    public function test_class_view_shows_slots_at_any_hour(): void
    {
        $u = $this->user();
        $data = $this->slot();
        $this->actingAs($u)->post(route('timetable.store'), $data);
        $this->actingAs($u)->get(route('timetable.index', ['class_id' => $data['class_id']]))
            ->assertOk()->assertSee('18:30 - 20:00');
    }

    public function test_refuses_a_second_slot_in_the_same_room_at_the_same_time(): void
    {
        $u = $this->user();
        $this->actingAs($u)->post(route('timetable.store'), $this->slot());
        $this->actingAs($u)->post(route('timetable.store'), $this->slot(['debut' => '19:00', 'fin' => '20:30']))
            ->assertSessionHasErrors('salle');
        $this->assertSame(1, TimetableSlot::count());

        // back-to-back in the same room, or same time in another room, is fine
        $this->actingAs($u)->post(route('timetable.store'), $this->slot(['debut' => '20:00', 'fin' => '21:30']))->assertSessionHas('success');
        $this->actingAs($u)->post(route('timetable.store'), $this->slot(['salle' => 'القاعة 4']))->assertSessionHas('success');
        $this->assertSame(3, TimetableSlot::count());
    }

    public function test_sunday_is_accepted_and_unknown_days_are_refused(): void
    {
        $u = $this->user();
        $this->actingAs($u)->post(route('timetable.store'), $this->slot(['jour' => 'Dimanche']))->assertSessionHas('success');
        $this->actingAs($u)->post(route('timetable.store'), $this->slot(['jour' => 'Funday']))->assertSessionHasErrors('jour');
    }

    public function test_each_level_gets_its_colour(): void
    {
        $mk = function (string $nom, array $levels, ?string $subject = null) {
            $c = SchoolClass::create(['nom' => $nom]);
            $c->syncLevels($levels);
            if ($subject) $c->setSubject(\App\Models\Subject::firstOrCreate(['nom' => $subject])->id);
            return $c->fresh();
        };
        $cat = fn ($c) => \App\Http\Controllers\TimetableController::category($c);
        $this->assertSame('bac2', $cat($mk('فيزياء 2 باك', ['2ème bac'], 'الفيزياء')));
        $this->assertSame('bac1', $cat($mk('فيزياء 1 باك', ['1ère bac'], 'الفيزياء')));
        $this->assertSame('college', $cat($mk('فرنسية اعدادي', ['1ère année collège', '2ème année collège'], 'اللغة الفرنسية')));
        $this->assertSame('suivi', $cat($mk('123 تتبع', ['1ère année primaire'], 'التتبع اليومي للدروس')));
        $this->assertSame('francais', $cat($mk('123 فرنسية', ['1ère année primaire'], 'اللغة الفرنسية')));
        $this->assertSame('quran', $cat($mk('القران الكريم', ['Maternelle', '3ème année primaire'], 'القرآن الكريم')));
        $this->assertSame('bac2', $cat($mk('الثانية بكالوريا رياضيات', [])));

        $u = $this->user();
        $c = SchoolClass::where('nom', 'فيزياء 2 باك')->first();
        $this->actingAs($u)->post(route('timetable.store'), ['class_id' => $c->id, 'jour' => 'Mardi', 'debut' => '18:30', 'fin' => '20:00', 'salle' => 'القاعة 3']);
        $this->actingAs($u)->get(route('timetable.index', ['vue' => 'salle']))->assertOk()
            ->assertSee('slot cat-bac2', false)->assertSee('tt-chip cat-bac2', false)->assertSee('الثانية باك');
    }
}
