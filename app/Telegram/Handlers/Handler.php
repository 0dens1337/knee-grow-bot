<?php

namespace App\Telegram\Handlers;

use App\Enums\NoteClef;
use App\Enums\NoteName;
use App\Models\Note;
use App\Services\NoteQuizService;
use DefStudio\Telegraph\Handlers\WebhookHandler;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Stringable;

class Handler extends WebhookHandler
{
    private const TREBLE_BUTTON = 'Угадать ноту (скрипичный ключ)';
    private const BACK_TO_MENU_BUTTON = 'Назад в меню';
    private const RETRY_BUTTON = 'Пройти еще раз';

    private const QUIZ_MESSAGE_ID_KEY = 'quiz_message_id';
    private const QUIZ_STATE_KEY = 'quiz_state';
    private const QUIZ_SIZE = 10;
    private const LEGACY_KEYBOARD_REMOVED_KEY = 'legacy_reply_keyboard_removed';

    public function __construct(
        private readonly NoteQuizService $noteQuizService,
    ) {
        parent::__construct();
    }

    public function start(): void
    {
        $this->sendMainMenu(
            "Привет! Я помогу тренировать чтение нот.\n\n"
            . "Нажми кнопку ниже, и начнем тренировку из 10 вопросов."
        );
    }

    protected function handleChatMessage(Stringable $text): void
    {
        $message = trim((string) $text);

        if ($message === self::TREBLE_BUTTON) {
            $this->startTrebleQuiz();

            return;
        }

        $this->sendMainMenu('Пока доступен только режим угадывания нот в скрипичном ключе.');
    }

    public function openTrebleQuiz(): void
    {
        $this->startTrebleQuiz();
    }

    public function answerNote(int $note, int $answer): void
    {
        $state = $this->getQuizState();

        if ($state === null) {
            $this->reply('Сессия завершена. Нажми «Пройти еще раз».', true);

            return;
        }

        $currentNoteId = $state['queue'][$state['position']] ?? null;

        if ($currentNoteId === null || $currentNoteId !== $note) {
            $this->reply('Этот вопрос уже обновился. Выбери ответ в актуальной карточке.', true);

            return;
        }

        $question = Note::query()->find($note);

        if ($question === null) {
            $this->reply('Не удалось найти текущую ноту. Попробуй начать заново.', true);
            $this->finishQuizWithError();

            return;
        }

        $selectedAnswer = NoteName::tryFrom($answer);

        if ($selectedAnswer === null) {
            $this->reply('Не удалось распознать выбранный вариант. Попробуй еще раз.', true);

            return;
        }

        $isCorrect = $question->name === $selectedAnswer;

        if ($isCorrect) {
            $state['correct']++;
            $feedback = 'Верно!';
        } else {
            $state['wrong']++;
            $state['wrong_notes'][] = $question->display_name;
            $feedback = "Неправильно, это нота {$question->display_name}.";
        }

        $this->reply($feedback, false);

        $state['position']++;
        $this->storeQuizState($state);

        if ($state['position'] >= count($state['queue'])) {
            $this->renderQuizSummary($this->messageId, $state);

            return;
        }

        $this->renderTrebleQuizQuestion($this->messageId);
    }

    public function backToMenu(): void
    {
        $this->chat->deleteMessage($this->messageId)->send();
        $this->chat->storage()->forget(self::QUIZ_MESSAGE_ID_KEY);
        $this->chat->storage()->forget(self::QUIZ_STATE_KEY);

        $this->reply('Возвращаю в меню.');
        $this->sendMainMenu('Выбери, что хочешь потренировать.');
    }

    private function startTrebleQuiz(): void
    {
        $this->deleteStoredQuizMessage();

        $queue = $this->buildQuizQueue();

        if (count($queue) === 0) {
            $this->chat
                ->message('В базе пока нет активных нот для скрипичного ключа. Добавь их в админке.')
                ->send();

            return;
        }

        $this->storeQuizState([
            'queue' => $queue,
            'position' => 0,
            'correct' => 0,
            'wrong' => 0,
            'wrong_notes' => [],
            'started_at' => time(),
        ]);

        $this->renderTrebleQuizQuestion();
    }

    private function sendMainMenu(string $message): void
    {
        $this->removeLegacyReplyKeyboardIfNeeded();

        $this->chat
            ->message($message)
            ->keyboard($this->buildMainMenuKeyboard())
            ->send();
    }

    private function renderTrebleQuizQuestion(?int $messageId = null): void
    {
        $state = $this->getQuizState();

        if ($state === null) {
            $this->sendMainMenu('Сессия не найдена. Нажми кнопку и начнем заново.');

            return;
        }

        $noteId = $state['queue'][$state['position']] ?? null;
        $note = $noteId !== null ? Note::query()->find($noteId) : null;

        if ($note === null) {
            $this->finishQuizWithError();

            return;
        }

        $imagePath = $note->imageAbsolutePath();

        if ($imagePath === null || ! File::exists($imagePath)) {
            $this->finishQuizWithError();

            return;
        }

        $questionNumber = $state['position'] + 1;
        $totalQuestions = count($state['queue']);
        $caption = "Вопрос {$questionNumber}/{$totalQuestions}\n"
            . "Какая это нота?\n\n"
            . "Ключ: {$note->clef_label}";
        $keyboard = $this->buildQuizKeyboard($note);

        if ($messageId !== null) {
            $this->chat
                ->editMedia($messageId)
                ->photo($imagePath)
                ->withData('media', json_encode([
                    'type' => 'photo',
                    'media' => 'attach://photo',
                    'caption' => $caption,
                    'parse_mode' => 'html',
                ]))
                ->keyboard($keyboard)
                ->send();

            $this->chat->storage()->set(self::QUIZ_MESSAGE_ID_KEY, $messageId);

            return;
        }

        $response = $this->chat
            ->photo($imagePath)
            ->html($caption)
            ->keyboard($keyboard)
            ->send();

        if ($response->telegraphOk() && $response->telegraphMessageId() !== null) {
            $this->chat->storage()->set(self::QUIZ_MESSAGE_ID_KEY, $response->telegraphMessageId());
        }
    }

    /**
     * @param array{
     *   queue: array<int, int>,
     *   position: int,
     *   correct: int,
     *   wrong: int,
     *   wrong_notes: array<int, string>,
     *   started_at: int
     * } $state
     */
    private function renderQuizSummary(int $messageId, array $state): void
    {
        $elapsedSeconds = max(0, time() - (int) ($state['started_at'] ?? time()));
        $minutes = intdiv($elapsedSeconds, 60);
        $seconds = $elapsedSeconds % 60;
        $elapsed = sprintf('%02d:%02d', $minutes, $seconds);

        $caption = "Тренировка завершена\n\n"
            . "Всего вопросов: " . count($state['queue']) . "\n"
            . "Правильно: {$state['correct']}\n"
            . "Неправильно: {$state['wrong']}\n"
            . "Время: {$elapsed}";

        $wrongNotes = $this->formatWrongNotesSummary($state['wrong_notes']);

        if ($wrongNotes !== null) {
            $caption .= "\n\nНоты с ошибками:\n{$wrongNotes}";
        }

        $this->chat
            ->editCaption($messageId)
            ->html($caption)
            ->keyboard($this->buildSummaryKeyboard())
            ->send();

        $this->chat->storage()->forget(self::QUIZ_STATE_KEY);
    }

    private function finishQuizWithError(): void
    {
        $this->chat->storage()->forget(self::QUIZ_STATE_KEY);
        $this->reply('Не удалось продолжить сессию. Нажми «Пройти еще раз».', true);
        $this->renderRestartPrompt($this->messageId);
    }

    private function renderRestartPrompt(int $messageId): void
    {
        $this->chat
            ->editCaption($messageId)
            ->html("Сессия остановлена из-за ошибки данных.\n\nНажми «Пройти еще раз».")
            ->keyboard($this->buildSummaryKeyboard())
            ->send();
    }

    private function deleteStoredQuizMessage(): void
    {
        $storedMessageId = $this->chat->storage()->get(self::QUIZ_MESSAGE_ID_KEY);

        if (! is_numeric($storedMessageId)) {
            return;
        }

        rescue(
            function () use ($storedMessageId): void {
                $this->chat->deleteMessage((int) $storedMessageId)->send();
            },
            report: false,
        );

        $this->chat->storage()->forget(self::QUIZ_MESSAGE_ID_KEY);
    }

    /**
     * @return array<int, int>
     */
    private function buildQuizQueue(): array
    {
        $ids = Note::query()
            ->where('clef', NoteClef::Treble)
            ->where('is_active', true)
            ->whereNotNull('image_path')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if (count($ids) === 0) {
            return [];
        }

        $queue = [];

        while (count($queue) < self::QUIZ_SIZE) {
            $batch = $ids;
            shuffle($batch);

            foreach ($batch as $id) {
                $queue[] = $id;

                if (count($queue) >= self::QUIZ_SIZE) {
                    break;
                }
            }
        }

        return $queue;
    }

    /**
     * @return array{
     *   queue: array<int, int>,
     *   position: int,
     *   correct: int,
     *   wrong: int,
     *   wrong_notes: array<int, string>,
     *   started_at: int
     * }|null
     */
    private function getQuizState(): ?array
    {
        $state = $this->chat->storage()->get(self::QUIZ_STATE_KEY);

        if (! is_array($state) || ! isset($state['queue']) || ! is_array($state['queue'])) {
            return null;
        }

        return [
            'queue' => array_map(fn ($id): int => (int) $id, $state['queue']),
            'position' => (int) ($state['position'] ?? 0),
            'correct' => (int) ($state['correct'] ?? 0),
            'wrong' => (int) ($state['wrong'] ?? 0),
            'wrong_notes' => array_values(array_map(
                fn ($note): string => (string) $note,
                is_array($state['wrong_notes'] ?? null) ? $state['wrong_notes'] : [],
            )),
            'started_at' => (int) ($state['started_at'] ?? time()),
        ];
    }

    /**
     * @param array{
     *   queue: array<int, int>,
     *   position: int,
     *   correct: int,
     *   wrong: int,
     *   wrong_notes: array<int, string>,
     *   started_at: int
     * } $state
     */
    private function storeQuizState(array $state): void
    {
        $this->chat->storage()->set(self::QUIZ_STATE_KEY, $state);
    }

    /**
     * @param array<int, string> $wrongNotes
     */
    private function formatWrongNotesSummary(array $wrongNotes): ?string
    {
        if (count($wrongNotes) === 0) {
            return null;
        }

        $counts = [];

        foreach ($wrongNotes as $noteName) {
            $counts[$noteName] = ($counts[$noteName] ?? 0) + 1;
        }

        $lines = [];

        foreach ($counts as $noteName => $count) {
            $lines[] = "{$noteName} x{$count}";
        }

        return implode("\n", $lines);
    }

    private function buildQuizKeyboard(Note $note): Keyboard
    {
        $answerButtons = $this->noteQuizService
            ->answerOptions($note->name)
            ->map(fn (NoteName $noteName): Button => Button::make($noteName->label())
                ->action('answerNote')
                ->param('note', $note->id)
                ->param('answer', $noteName->value))
            ->all();

        return Keyboard::make()
            ->buttons($answerButtons)
            ->chunk(2)
            ->row([
                Button::make(self::BACK_TO_MENU_BUTTON)->action('backToMenu'),
            ]);
    }

    private function buildMainMenuKeyboard(): Keyboard
    {
        return Keyboard::make()
            ->row([
                Button::make(self::TREBLE_BUTTON)->action('openTrebleQuiz'),
            ]);
    }

    private function buildSummaryKeyboard(): Keyboard
    {
        return Keyboard::make()
            ->row([
                Button::make(self::RETRY_BUTTON)->action('openTrebleQuiz'),
            ])
            ->row([
                Button::make(self::BACK_TO_MENU_BUTTON)->action('backToMenu'),
            ]);
    }

    private function removeLegacyReplyKeyboardIfNeeded(): void
    {
        $alreadyRemoved = $this->chat->storage()->get(self::LEGACY_KEYBOARD_REMOVED_KEY, false);

        if ($alreadyRemoved) {
            return;
        }

        $this->chat
            ->message('Обновил меню: кнопки теперь прямо под сообщением.')
            ->removeReplyKeyboard()
            ->send();

        $this->chat->storage()->set(self::LEGACY_KEYBOARD_REMOVED_KEY, true);
    }
}
