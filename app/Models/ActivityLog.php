<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Who did what": one row per change made by a logged-in user (create / update / delete of the main records,
 * logins and logouts). Written by App\Observers\ActivityObserver; shown on the admin page «حركات المستخدمين».
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'label', 'changes', 'ip'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    private static ?bool $ready = null;

    /** The host may not run migrations on deploy: create the table on first use when it is missing. */
    public static function ensureTable(): bool
    {
        if (self::$ready !== null) return self::$ready;
        try {
            if (! Schema::hasTable('activity_logs')) {
                Schema::create('activity_logs', function (Blueprint $t) {
                    $t->id();
                    $t->unsignedBigInteger('user_id')->nullable()->index();
                    $t->string('action', 20);
                    $t->string('subject_type', 40)->nullable()->index();
                    $t->unsignedBigInteger('subject_id')->nullable();
                    $t->string('label')->nullable();
                    $t->text('changes')->nullable();
                    $t->string('ip', 45)->nullable();
                    $t->timestamp('created_at')->nullable()->index();
                });
            }
            return self::$ready = true;
        } catch (\Throwable $e) {
            report($e);
            return self::$ready = false;
        }
    }

    /** Record one entry; never breaks the action that triggered it. */
    public static function record(string $action, ?string $type = null, $id = null, ?string $label = null, ?array $changes = null, ?int $userId = null): void
    {
        try {
            if (! self::ensureTable()) return;
            static::create([
                'user_id' => $userId ?? auth()->id(),
                'action' => $action,
                'subject_type' => $type,
                'subject_id' => $id,
                'label' => $label !== null ? mb_substr($label, 0, 190) : null,
                'changes' => $changes ?: null,
                'ip' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
