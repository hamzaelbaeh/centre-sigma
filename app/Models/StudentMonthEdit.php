<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One month of a student edited by hand: its lines replace the automatic ones. See App\Services\StudentMonths. */
class StudentMonthEdit extends Model
{
    protected $fillable = ['student_id', 'periode', 'lines', 'original', 'user_id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'original' => 'array'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
}
