<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SchoolClass extends Model
{
    protected $table = 'classes';
    protected $fillable = ['nom','niveau','salle','room_id','teacher_id','capacite','school_year_id','date_debut'];
    protected $casts = ['date_debut' => 'date'];

    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class); }
    public function room(): BelongsTo { return $this->belongsTo(Room::class); }
    public function schoolYear(): BelongsTo { return $this->belongsTo(SchoolYear::class); }
    public function students(): BelongsToMany {
        return $this->belongsToMany(Student::class, 'class_student', 'class_id', 'student_id')->withTimestamps();
    }
    public function subjects(): BelongsToMany { return $this->belongsToMany(Subject::class, 'class_subject', 'class_id', 'subject_id'); }

    /** The single subject taught by this class (one subject per class), null while none was chosen. */
    public function getSubjectAttribute(): ?Subject { return $this->subjects->first(); }

    /** Set (or clear) the class subject; a class has exactly one subject. */
    public function setSubject(?int $subjectId): void
    {
        $this->subjects()->sync($subjectId ? [$subjectId] : []);
        $this->unsetRelation('subjects');
    }
    public function timetableSlots(): HasMany { return $this->hasMany(TimetableSlot::class, 'class_id'); }
    public function fee(): HasOne { return $this->hasOne(Fee::class, 'class_id'); }
    public function getOccupancyAttribute(): int { return $this->students()->where('students.statut','Actif')->count(); }
    public function classLevels(): HasMany { return $this->hasMany(ClassLevel::class, 'class_id'); }

    public function levelList(): array
    {
        $this->loadMissing('classLevels');
        return \App\Services\ClassNiveaux::ordered($this->classLevels->pluck('niveau')->all());
    }

    public function syncLevels(array $niveaux): void
    {
        $niveaux = \App\Services\ClassNiveaux::ordered($niveaux);
        $current = \App\Services\ClassNiveaux::ordered($this->classLevels()->pluck('niveau')->all());
        if ($current === $niveaux) {
            return;
        }
        $this->classLevels()->delete();
        foreach ($niveaux as $niveau) {
            $this->classLevels()->create(['niveau' => $niveau]);
        }
        $this->unsetRelation('classLevels');
    }


    /** Period billing: the class is active (its students are invoiced) once its start date is set and reached. */
    public function isActiveOn(\Carbon\CarbonInterface $date): bool
    {
        return $this->date_debut !== null && $this->date_debut->lte($date);
    }

    /** Sync salle display string from the linked room name. */
    public function syncSalleFromRoom(?Room $room = null): void
    {
        $room = $room ?? $this->room;
        if ($room) {
            $this->salle = $room->nom;
        }
    }
}
