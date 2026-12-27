<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student left one subject (last day: stop_on) for another one (first day: start_on). See App\Services\SubjectSwitches. */
class SubjectSwitch extends Model
{
    protected $fillable = ['student_id', 'old_subject_id', 'old_class_id', 'old_prix', 'stop_on', 'new_subject_id', 'new_class_id', 'new_prix', 'start_on', 'user_id'];

    protected function casts(): array
    {
        return ['old_prix' => 'decimal:2', 'new_prix' => 'decimal:2', 'stop_on' => 'date', 'start_on' => 'date'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function oldSubject(): BelongsTo { return $this->belongsTo(Subject::class, 'old_subject_id'); }
    public function newSubject(): BelongsTo { return $this->belongsTo(Subject::class, 'new_subject_id'); }
    public function oldClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'old_class_id'); }
    public function newClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'new_class_id'); }
}
