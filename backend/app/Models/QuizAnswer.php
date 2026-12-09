<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table quiz_answers [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class QuizAnswer extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'quiz_answers';

    protected function casts(): array
    {
        return [
            'answer_data' => 'array',
            'score' => 'decimal:3',
        ];
    }

    /** attempt_id → quiz_attempts.id */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'attempt_id');
    }

    /** question_id → quiz_questions.id */
    public function question(): BelongsTo
    {
        return $this->belongsTo(QuizQuestion::class, 'question_id');
    }
}
