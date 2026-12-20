<?php

namespace App\Support;

/**
 * Русское форматирование: деньги, склонения, сроки.
 */
final class Ru
{
    public const NBSP = "\u{00A0}";

    /** 13178600 → «131 786,00 ₽» (неразрывные пробелы). */
    public static function money(int $kopecks, bool $sign = true): string
    {
        $rub = intdiv($kopecks, 100);
        $kop = $kopecks % 100;
        $s = number_format($rub, 0, ',', self::NBSP).','.str_pad((string) $kop, 2, '0', STR_PAD_LEFT);

        return $sign ? $s.self::NBSP.'₽' : $s;
    }

    /** plural(5, 'позиция', 'позиции', 'позиций') → «позиций». */
    public static function plural(int $n, string $one, string $few, string $many): string
    {
        $n = abs($n) % 100;
        $n1 = $n % 10;
        if ($n > 10 && $n < 20) {
            return $many;
        }
        if ($n1 > 1 && $n1 < 5) {
            return $few;
        }
        if ($n1 === 1) {
            return $one;
        }

        return $many;
    }

    /** «2-3 рабочих дня после оплаты» → «2–3 рабочих дня после оплаты». */
    public static function eta(?string $eta): ?string
    {
        return $eta === null ? null : preg_replace('/(\d)\s*-\s*(\d)/u', '$1–$2', $eta);
    }

    /** Максимальное число дней в строке срока (для «самой долгой» позиции). */
    public static function etaUpperDays(?string $eta): int
    {
        if ($eta === null || ! preg_match_all('/\d+/', $eta, $m)) {
            return 0;
        }

        return max(array_map('intval', $m[0]));
    }

    /** Сумма прописью: «Сто тридцать одна тысяча семьсот восемьдесят шесть рублей 00 копеек». */
    public static function amountInWords(int $kopecks): string
    {
        $rub = intdiv($kopecks, 100);
        $kop = str_pad((string) ($kopecks % 100), 2, '0', STR_PAD_LEFT);
        $words = $rub === 0 ? 'ноль' : self::numberToWords($rub);
        $text = $words.' '.self::plural($rub, 'рубль', 'рубля', 'рублей').' '.$kop.' '
            .self::plural((int) $kop, 'копейка', 'копейки', 'копеек');

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    private static function numberToWords(int $n): string
    {
        $units = [
            ['', 'один', 'два', 'три', 'четыре', 'пять', 'шесть', 'семь', 'восемь', 'девять'],
            ['', 'одна', 'две', 'три', 'четыре', 'пять', 'шесть', 'семь', 'восемь', 'девять'],
        ];
        $teens = ['десять', 'одиннадцать', 'двенадцать', 'тринадцать', 'четырнадцать', 'пятнадцать',
            'шестнадцать', 'семнадцать', 'восемнадцать', 'девятнадцать'];
        $tens = ['', '', 'двадцать', 'тридцать', 'сорок', 'пятьдесят', 'шестьдесят', 'семьдесят', 'восемьдесят', 'девяносто'];
        $hundreds = ['', 'сто', 'двести', 'триста', 'четыреста', 'пятьсот', 'шестьсот', 'семьсот', 'восемьсот', 'девятьсот'];
        // [одна форма, несколько, много, женский род]
        $groups = [
            ['', '', '', 0],
            ['тысяча', 'тысячи', 'тысяч', 1],
            ['миллион', 'миллиона', 'миллионов', 0],
            ['миллиард', 'миллиарда', 'миллиардов', 0],
        ];

        $parts = [];
        $g = 0;
        while ($n > 0) {
            $chunk = $n % 1000;
            $n = intdiv($n, 1000);
            if ($chunk > 0) {
                $w = [];
                $w[] = $hundreds[intdiv($chunk, 100)];
                $rest = $chunk % 100;
                if ($rest >= 10 && $rest < 20) {
                    $w[] = $teens[$rest - 10];
                } else {
                    $w[] = $tens[intdiv($rest, 10)];
                    $w[] = $units[$groups[$g][3]][$rest % 10];
                }
                if ($g > 0) {
                    $w[] = self::plural($chunk, $groups[$g][0], $groups[$g][1], $groups[$g][2]);
                }
                array_unshift($parts, implode(' ', array_filter($w)));
            }
            $g++;
        }

        return implode(' ', $parts);
    }
}
