<?php

namespace App\Support;

/** Datas de acontecimentos (perda, achado): já passaram, contadas no fuso de Luanda. */
class EventDate
{
    public const EARLIEST = '2000-01-01';

    /** @return array<int, string> */
    public static function rules(): array
    {
        return [
            'nullable', 'date_format:Y-m-d',
            'after_or_equal:'.self::EARLIEST,
            'before_or_equal:'.self::today(),
        ];
    }

    public static function today(): string
    {
        return now('Africa/Luanda')->toDateString();
    }
}
