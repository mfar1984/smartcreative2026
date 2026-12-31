<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One question of a set: its text, four answers, which is right, how long
 * players get, and what it is worth.
 */
class QuizQuestion extends Model
{
    /** How long players may be given, in seconds. */
    public const TIMES = [10, 20, 30, 60];

    /** What a question is worth, and the most points a correct answer earns. */
    public const POINTS = ['standard' => 1000, 'double' => 2000, 'none' => 0];

    public const POINT_NAMES = ['standard' => 'Standard · 1,000', 'double' => 'Double · 2,000', 'none' => 'No points'];

    public const LETTERS = ['A', 'B', 'C', 'D'];

    protected $fillable = ['quiz_set_id', 'position', 'text', 'image_path', 'answers', 'correct', 'seconds', 'points'];

    protected $attributes = ['correct' => 0, 'seconds' => 20, 'points' => 'standard'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'correct' => 'integer', 'seconds' => 'integer'];
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(QuizSet::class, 'quiz_set_id');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function correctAnswer(): string
    {
        return (string) ($this->answers[$this->correct] ?? '');
    }

    /**
     * The question as a session keeps it.
     *
     * @return array{text: string, image: ?string, answers: array<int, string>, correct: int, seconds: int, points: string}
     */
    public function forSession(): array
    {
        return [
            'text' => $this->text,
            'image' => $this->imageUrl(),
            'answers' => array_values($this->answers),
            'correct' => $this->correct,
            'seconds' => $this->seconds,
            'points' => $this->points,
        ];
    }
}
