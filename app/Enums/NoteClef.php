<?php

namespace App\Enums;

enum NoteClef: int
{
    case Treble = 1;
    case Bass = 2;

    public function label(): string
    {
        return match ($this) {
            self::Treble => 'Скрипичный ключ',
            self::Bass => 'Басовый ключ',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
