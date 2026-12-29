<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The drawer of a user: a hand count («count») or money taken out of it («out»). What they collect is in PaymentTransaction. */
class CashMove extends Model
{
    protected $fillable = ['user_id', 'kind', 'montant', 'date', 'note', 'created_by'];
    protected function casts(): array { return ['date' => 'date', 'montant' => 'decimal:2']; }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    private static bool $ready = false;

    public static function createTable(): void
    {
        if (Schema::hasTable('cash_moves')) return;
        Schema::create('cash_moves', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('kind', 10);
            $t->decimal('montant', 10, 2);
            $t->date('date');
            $t->string('note', 150)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
    }

    /** The host runs no migrations on deploy: create the table on first use, never inside a transaction. */
    public static function ensureTable(): bool
    {
        if (self::$ready) return true;
        if (DB::transactionLevel() > 0 && !Schema::hasTable('cash_moves')) return false;
        self::createTable();
        return self::$ready = true;
    }

    /**
     * What the drawer must hold now: last count + cash collected since - money taken out since. Null when never counted.
     * A count is the state at the end of its day; made on the day itself, what is recorded later that day is added.
     * @return array{count:CashMove, in:float, out:float, total:float}|null
     */
    public static function balance(int $userId): ?array
    {
        if (!self::ensureTable()) return null;
        $count = self::where('user_id', $userId)->where('kind', 'count')->orderByDesc('date')->orderByDesc('id')->first();
        if (!$count) return null;
        $day = $count->date->toDateString();
        $since = function ($q) use ($count, $day) {
            $q->whereDate('date', '>', $day);
            if ($count->created_at->toDateString() === $day) {
                $q->orWhere(fn ($w) => $w->whereDate('date', $day)->where('created_at', '>', $count->created_at));
            }
        };
        $in = PaymentTransaction::ensureUserColumn()
            ? round((float) PaymentTransaction::where('user_id', $userId)->where(fn ($q) => $q->whereNull('mode')->orWhere('mode', 'Espèces'))->where($since)->sum('montant'), 2) : 0.0;
        $out = round((float) self::where('user_id', $userId)->where('kind', 'out')->where($since)->sum('montant'), 2);
        return ['count' => $count, 'in' => $in, 'out' => $out, 'total' => round((float) $count->montant + $in - $out, 2)];
    }
}
