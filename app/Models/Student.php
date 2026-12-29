<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    /** Stable stored values for academic level (translated in lang files). */
    public const NIVEAUX_SCOLAIRES = [
        'Maternelle',
        '1ère année primaire',
        '2ème année primaire',
        '3ème année primaire',
        '4ème année primaire',
        '5ème année primaire',
        '6ème année primaire',
        '1ère année collège',
        '2ème année collège',
        '3ème année collège',
        'Tronc commun',
        '1ère bac',
        '2ème bac',
        'Non scolarisé',
    ];

    protected $fillable = [
        'matricule','nom','prenom','date_naissance','lieu_naissance','sexe','cin','telephone',
        'email','adresse','niveau_scolaire','class_id','date_inscription','statut','code_massar','photo','school_year_id','suspendu_at','retire_at',
    ];
    protected function casts(): array
    {
        return ['date_naissance'=>'date','date_inscription'=>'date','suspendu_at'=>'datetime','retire_at'=>'datetime'];
    }
    /** Every word typed is in the last name, the first name or the matricule: the full name finds the student too. */
    public function scopeNamed($q, string $text)
    {
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $q->where(fn ($s) => $s->where('nom', 'like', "%$w%")->orWhere('prenom', 'like', "%$w%")->orWhere('matricule', 'like', "%$w%"));
        }
        return $q;
    }
    /** $value as in ClassNiveaux::filter(); anything unknown filters nothing. */
    public function scopeOfLevel($q, ?string $value)
    {
        $levels = \App\Services\ClassNiveaux::filter($value);
        if ($levels === null) return $q;
        return $q->where(fn ($w) => $w->whereIn('niveau_scolaire', array_filter($levels, fn ($l) => $l !== null))
            ->when(in_array(null, $levels, true), fn ($n) => $n->orWhereNull('niveau_scolaire')));
    }
    public function getFullNameAttribute(): string { return trim($this->nom.' '.$this->prenom); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
    public function schoolClasses(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'class_student', 'student_id', 'class_id')->withTimestamps();
    }
    /** Keep students.class_id in sync with the first (lowest id) attached class. */
    public function refreshPrimaryClassId(): void
    {
        $firstId = $this->schoolClasses()->orderBy('classes.id')->min('classes.id');
        if ((int) ($this->class_id ?? 0) !== (int) ($firstId ?? 0)) {
            $this->forceFill(['class_id' => $firstId])->save();
        }
    }
    public function schoolYear(): BelongsTo { return $this->belongsTo(SchoolYear::class); }
    public function parents(): BelongsToMany { return $this->belongsToMany(ParentGuardian::class, 'parent_student', 'student_id', 'parent_id'); }
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'student_subject')
            ->withPivot('prix')
            ->withTimestamps();
    }
    /** The registration invoice (first monthly invoice carrying the full-month/credit data, else the first one). */
    public function registrationPayment(): ?Payment
    {
        $q = Payment::where('student_id', $this->id)->where('type', 'Mensualité')->where('statut', '!=', 'Annulé');
        return (clone $q)->whereNotNull('full_amount')->orderBy('periode')->orderBy('id')->first()
            ?? $q->orderBy('periode')->orderBy('id')->first();
    }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
    public function attendances(): HasMany { return $this->hasMany(Attendance::class); }
    public function alerts(): HasMany { return $this->hasMany(StudentAlert::class); }
    public function departures(): HasMany { return $this->hasMany(Departure::class); }

    /** Sum of enrolled subject prices (pivot.prix, else subject.prix as safety). */
    public function monthlyFeeAmount(): float
    {
        $this->loadMissing('subjects');
        return (float) $this->subjects->sum(function (Subject $subject) {
            $pivotPrix = $subject->pivot->prix ?? null;
            return $pivotPrix !== null && $pivotPrix !== ''
                ? (float) $pivotPrix
                : (float) ($subject->prix ?? 0);
        });
    }
}
