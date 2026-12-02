<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Price of one subject for one student for one month only (a one-month discount). */
class StudentPriceOverride extends Model
{
    protected $fillable = ['student_id', 'subject_id', 'periode', 'prix'];

    protected function casts(): array
    {
        return ['prix' => 'decimal:2'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
}
