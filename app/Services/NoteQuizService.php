<?php

namespace App\Services;

use App\Enums\NoteClef;
use App\Enums\NoteName;
use App\Models\Note;
use Illuminate\Support\Collection;

class NoteQuizService
{
    public function randomNote(NoteClef $clef): ?Note
    {
        return Note::query()
            ->where('clef', $clef)
            ->where('is_active', true)
            ->whereNotNull('image_path')
            ->inRandomOrder()
            ->first();
    }

    /**
     * @return Collection<int, NoteName>
     */
    public function answerOptions(NoteName $correctAnswer, int $limit = 4): Collection
    {
        $wrongAnswers = collect(NoteName::cases())
            ->reject(fn (NoteName $noteName): bool => $noteName === $correctAnswer)
            ->shuffle()
            ->take(max(0, $limit - 1));

        return $wrongAnswers
            ->push($correctAnswer)
            ->shuffle()
            ->values();
    }
}
