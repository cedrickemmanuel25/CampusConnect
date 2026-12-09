<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table jury_sessions [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class JurySession extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'jury_sessions';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** class_id → classes.id */
    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_id');
    }

    /** semester_id → semesters.id */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    /** rule_id → grading_rules.id */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(GradingRule::class, 'rule_id');
    }

    /** original_jury_id → jury_sessions.id */
    public function originalJury(): BelongsTo
    {
        return $this->belongsTo(JurySession::class, 'original_jury_id');
    }
}
