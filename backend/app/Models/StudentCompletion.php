<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table student_completions [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class StudentCompletion extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'student_completions';

    protected function casts(): array
    {
        return [
            'completion_date' => 'date:Y-m-d',
            'alumni_access' => 'boolean',
        ];
    }

    /** student_id → students.id */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** decision_id → jury_decisions.id */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(JuryDecision::class, 'decision_id');
    }

    /** actor_id → institution_users.id */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'actor_id');
    }
}
