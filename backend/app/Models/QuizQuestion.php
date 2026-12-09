<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table quiz_questions [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class QuizQuestion extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'quiz_questions';

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'options' => 'array',
            'answer_key' => 'array',
            'points' => 'decimal:3',
        ];
    }

    /** assessment_id → assessments.id */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }
}
