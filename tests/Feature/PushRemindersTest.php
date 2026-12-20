<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\PushSubscription;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\PushReminders;
use App\Services\WebPush;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function teacherUser(): array
    {
        $t = Teacher::create(['nom' => 'عبد العالي', 'prenom' => '', 'statut' => 'Actif']);
        $u = User::create(['username' => 'prof', 'name' => 'P', 'password' => 'secret-pass', 'role' => 'Enseignant', 'teacher_id' => $t->id, 'is_active' => true]);
        return [$t, $u];
    }

    private function subscribe(User $u): void
    {
        [$raw] = WebPush::newKeyPair();
        PushSubscription::create(['user_id' => $u->id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'.$u->id,
            'endpoint_hash' => hash('sha256', 'e'.$u->id), 'p256dh' => WebPush::b64u($raw), 'auth' => WebPush::b64u(random_bytes(16))]);
    }

    public function test_payload_encryption_follows_rfc8291_and_decrypts(): void
    {
        // The browser side: its key pair and auth secret.
        [$uaPub, $uaPem] = WebPush::newKeyPair();
        $auth = random_bytes(16);
        $body = WebPush::encrypt('{"title":"سلام"}', $uaPub, $auth);

        // Decrypt as the browser would.
        $salt = substr($body, 0, 16);
        $this->assertSame(4096, unpack('N', substr($body, 16, 4))[1]);
        $idlen = ord($body[20]);
        $asPub = substr($body, 21, $idlen);
        $rest = substr($body, 21 + $idlen);
        $shared = openssl_pkey_derive(WebPush::publicPem($asPub), openssl_pkey_get_private($uaPem), 32);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPub.$asPub, $auth);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $plain = openssl_decrypt(substr($rest, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($rest, -16));
        $this->assertSame('{"title":"سلام"}'."\x02", $plain);
    }

    public function test_teacher_can_turn_on_notifications_and_gets_a_test_one(): void
    {
        Http::fake(['*' => Http::response('', 201)]);
        [, $u] = $this->teacherUser();
        [$raw] = WebPush::newKeyPair();
        $this->actingAs($u)->postJson(route('push.subscribe'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz',
            'keys' => ['p256dh' => WebPush::b64u($raw), 'auth' => WebPush::b64u(random_bytes(16))],
        ])->assertOk()->assertJson(['ok' => true, 'test_sent' => true]);

        $this->assertSame(1, PushSubscription::count());
        Http::assertSent(fn ($r) => str_starts_with($r->header('Authorization')[0], 'vapid t=') && $r->header('Content-Encoding')[0] === 'aes128gcm');
        $this->get(route('sessions.index'))->assertOk()->assertSee('فعّل الإشعارات فهاد الجهاز');
    }

    public function test_reminder_two_hours_before_the_session_goes_once(): void
    {
        Http::fake(['*' => Http::response('', 201)]);
        [$t, $u] = $this->teacherUser();
        $this->subscribe($u);
        $c = SchoolClass::create(['nom' => 'فيزياء 2 باك', 'teacher_id' => $t->id, 'date_debut' => '2026-11-01']);
        ClassSession::create(['class_id' => $c->id, 'date' => '2026-12-20', 'debut' => '18:30', 'fin' => '20:00']);

        $this->assertSame(0, PushReminders::run(Carbon::parse('2026-12-20 16:00', ClassSession::TZ))); // 2h30 before
        $this->assertSame(1, PushReminders::run(Carbon::parse('2026-12-20 16:31', ClassSession::TZ)));
        $this->assertSame(0, PushReminders::run(Carbon::parse('2026-12-20 16:40', ClassSession::TZ))); // already sent
        Http::assertSentCount(1);
    }

    public function test_monday_reminder_to_plan_the_week_goes_once(): void
    {
        Http::fake(['*' => Http::response('', 201)]);
        [, $u] = $this->teacherUser();
        $this->subscribe($u);
        $this->assertSame(0, PushReminders::run(Carbon::parse('2026-12-21 07:30', ClassSession::TZ)));
        $this->assertSame(1, PushReminders::run(Carbon::parse('2026-12-21 08:05', ClassSession::TZ)));
        $this->assertSame(0, PushReminders::run(Carbon::parse('2026-12-21 12:00', ClassSession::TZ)));
        $this->assertSame(0, PushReminders::run(Carbon::parse('2026-12-22 08:05', ClassSession::TZ))); // Tuesday
    }

    public function test_dropped_subscription_is_removed(): void
    {
        Http::fake(['*' => Http::response('', 410)]);
        [, $u] = $this->teacherUser();
        $this->subscribe($u);
        WebPush::toUsers([$u], 't', 'b');
        $this->assertSame(0, PushSubscription::count());
    }
}
