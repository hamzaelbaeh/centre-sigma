<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class PaymentTransaction extends Model
{
    protected $fillable = ['payment_id','date','montant','mode','reference','user_id'];
    protected function casts(): array
    {
        return ['date'=>'date','montant'=>'decimal:2'];
    }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    /** Users who can hold the centre's money, offered to an admin who records for someone else. */
    public static function receivers(): \Illuminate\Support\Collection
    {
        if (!auth()->user()?->isAdmin()) return collect();
        return User::where('is_active', true)->where('role', '!=', User::TEACHER_ROLE)->orderBy('name')->get(['id', 'name', 'username']);
    }

    /** «شكون قبض» of a form: only an admin can name someone else (null = the logged-in user). */
    public static function receiverFrom(\Illuminate\Http\Request $request): ?int
    {
        if (!$request->user()?->isAdmin()) return null;
        $id = $request->validate(['recu_par' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(self::receivers()->pluck('id')->all())]],
            ['recu_par.*' => 'اختار شكون قبض الفلوس.'])['recu_par'] ?? null;
        return $id ? (int) $id : null;
    }

    private static ?bool $hasUser = null;

    /** The host runs no migrations on deploy: add the "who recorded it" column on first use when it is missing. */
    public static function ensureUserColumn(): bool
    {
        if (self::$hasUser !== null) return self::$hasUser;
        try {
            if (!Schema::hasColumn('payment_transactions', 'user_id')) {
                Schema::table('payment_transactions', function (Blueprint $t) {
                    $t->unsignedBigInteger('user_id')->nullable()->index();
                });
            }
            return self::$hasUser = true;
        } catch (\Throwable $e) {
            report($e);
            return self::$hasUser = false;
        }
    }

    protected static function booted(): void
    {
        // Every cash entry remembers the logged-in user who recorded it (their "cash register").
        static::creating(function (PaymentTransaction $t) {
            if (self::ensureUserColumn()) {
                $t->user_id ??= auth()->id();
            } else {
                unset($t->user_id);
            }
        });
    }
}
