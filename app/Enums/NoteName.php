<?php

namespace App\Enums;

enum NoteName: int
{
    case C = 1;
    case D = 2;
    case E = 3;
    case F = 4;
    case G = 5;
    case A = 6;
    case B = 7;

    public function label(): string
    {
        return match ($this) {
            self::C => 'До',
            self::D => 'Ре',
            self::E => 'Ми',
            self::F => 'Фа',
            self::G => 'Соль',
            self::A => 'Ля',
            self::B => 'Си',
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
