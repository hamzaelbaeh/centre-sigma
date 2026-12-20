<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Web Push (phone/computer notifications through Chrome) with PHP's own openssl:
 * VAPID (RFC 8292) and aes128gcm payload encryption (RFC 8291). No extra package.
 * The VAPID key pair is made once and kept in the settings row.
 */
class WebPush
{
    /** DER prefix of a P-256 public key (SubjectPublicKeyInfo) before the 65 raw bytes. */
    private const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function enabled(): bool
    {
        return Schema::hasTable('push_subscriptions') && Schema::hasColumn('settings', 'vapid_public');
    }

    /** [public key b64url (raw 65 bytes), private key PEM] — created on first use. */
    public static function vapid(): array
    {
        $s = Setting::current();
        if (! $s->vapid_public || ! $s->vapid_private) {
            [$raw, $pem] = self::newKeyPair();
            $s->forceFill(['vapid_public' => self::b64u($raw), 'vapid_private' => encrypt($pem)])->save();
        }
        return [$s->vapid_public, decrypt($s->vapid_private)];
    }

    public static function publicKey(): string
    {
        return self::vapid()[0];
    }

    /** Send to every device of these users. Returns how many devices accepted it. */
    public static function toUsers(iterable $users, string $title, string $body, string $url = '/'): int
    {
        $ids = collect($users)->map(fn ($u) => $u instanceof User ? $u->id : (int) $u)->all();
        $ok = 0;
        foreach (PushSubscription::whereIn('user_id', $ids)->get() as $sub) {
            if (self::send($sub, ['title' => $title, 'body' => $body, 'url' => $url])) $ok++;
        }
        return $ok;
    }

    public static function send(PushSubscription $sub, array $payload): bool
    {
        try {
            [$pub, $pem] = self::vapid();
            $body = self::encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE), self::b64d($sub->p256dh), self::b64d($sub->auth));
            $p = parse_url($sub->endpoint);
            $jwt = self::jwt(['aud' => $p['scheme'].'://'.$p['host'], 'exp' => time() + 12 * 3600, 'sub' => rtrim(config('app.url'), '/') ?: 'mailto:admin@localhost'], $pem);
            $res = Http::timeout(10)->withHeaders([
                'Authorization' => 'vapid t='.$jwt.', k='.$pub,
                'TTL' => '7200',
                'Urgency' => 'high',
                'Content-Encoding' => 'aes128gcm',
            ])->withBody($body, 'application/octet-stream')->post($sub->endpoint);

            if ($res->status() === 404 || $res->status() === 410) { // the browser dropped it
                $sub->delete();
                return false;
            }
            if ($res->successful()) {
                $sub->forceFill(['last_ok_at' => now()])->save();
                return true;
            }
            Log::warning('webpush '.$res->status().' '.substr($res->body(), 0, 200));
        } catch (\Throwable $e) {
            Log::warning('webpush '.$e->getMessage());
        }
        return false;
    }

    /** RFC 8291 aes128gcm body for one record. */
    public static function encrypt(string $plain, string $uaPublic, string $authSecret, ?string $salt = null, ?array $asKeys = null): string
    {
        [$asPublic, $asPem] = $asKeys ?? self::newKeyPair();
        $salt ??= random_bytes(16);
        $shared = openssl_pkey_derive(self::publicPem($uaPublic), openssl_pkey_get_private($asPem), 32);
        if ($shared === false) throw new \RuntimeException('ECDH failed');

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPublic.$asPublic, $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag = '';
        $ct = openssl_encrypt($plain."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

        return $salt.pack('N', 4096).chr(strlen($asPublic)).$asPublic.$ct.$tag;
    }

    /** [raw uncompressed public key (65 bytes), private PEM] */
    public static function newKeyPair(): array
    {
        $opt = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        $k = openssl_pkey_new($opt);
        if ($k === false) { // Windows PHP without OPENSSL_CONF
            $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
            if (is_file($cnf)) $k = openssl_pkey_new($opt + ['config' => $cnf]);
        }
        if ($k === false) throw new \RuntimeException('openssl cannot make EC keys');
        $d = openssl_pkey_get_details($k)['ec'];
        if (! openssl_pkey_export($k, $pem) && isset($cnf)) openssl_pkey_export($k, $pem, null, ['config' => $cnf]);
        $raw = "\x04".str_pad($d['x'], 32, "\0", STR_PAD_LEFT).str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
        return [$raw, $pem];
    }

    public static function publicPem(string $raw)
    {
        $der = hex2bin(self::P256_SPKI_PREFIX).$raw;
        return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n");
    }

    private static function jwt(array $claims, string $pem): string
    {
        $input = self::b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::b64u(json_encode($claims));
        openssl_sign($input, $der, $pem, OPENSSL_ALGO_SHA256);
        return $input.'.'.self::b64u(self::derToRaw($der));
    }

    /** ECDSA DER signature → r||s (64 bytes) as JWS wants. */
    private static function derToRaw(string $der): string
    {
        $o = 3; // 0x30 len 0x02
        if (ord($der[1]) & 0x80) $o += ord($der[1]) & 0x7f;
        $rl = ord($der[$o]);
        $r = substr($der, $o + 1, $rl);
        $o += 1 + $rl + 1;
        $sl = ord($der[$o]);
        $s = substr($der, $o + 1, $sl);
        $fix = fn ($x) => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
        return $fix($r).$fix($s);
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64d(string $s): string
    {
        return base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4));
    }
}
