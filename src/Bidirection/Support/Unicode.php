<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Support;

use Hussein\Bidirection\Data\UnicodeData;
use InvalidArgumentException;

/** UTF-8 and Unicode-property helpers used by the BiDi engine. */
final class Unicode
{
    private function __construct() {}

    public static function assertValidUtf8(string $text): void
    {
        if (preg_match('//u', $text) !== 1) {
            throw new InvalidArgumentException('Text must be valid UTF-8.');
        }
    }

    /** @return list<int> */
    public static function toCodePoints(string $text): array
    {
        self::assertValidUtf8($text);

        $points = [];
        $length = strlen($text);

        for ($offset = 0; $offset < $length;) {
            $first = ord($text[$offset++]);

            if ($first < 0x80) {
                $points[] = $first;

                continue;
            }

            if ($first < 0xE0) {
                $second = ord($text[$offset++]);
                $points[] = (($first & 0x1F) << 6) | ($second & 0x3F);

                continue;
            }

            if ($first < 0xF0) {
                $second = ord($text[$offset++]);
                $third = ord($text[$offset++]);
                $points[] = (($first & 0x0F) << 12)
                    | (($second & 0x3F) << 6)
                    | ($third & 0x3F);

                continue;
            }

            $second = ord($text[$offset++]);
            $third = ord($text[$offset++]);
            $fourth = ord($text[$offset++]);

            $points[] = (($first & 0x07) << 18)
                | (($second & 0x3F) << 12)
                | (($third & 0x3F) << 6)
                | ($fourth & 0x3F);
        }

        return $points;
    }

    /** @param list<int> $points */
    public static function fromCodePoints(array $points): string
    {
        $text = '';

        foreach ($points as $point) {
            if (! self::isScalar($point)) {
                throw new InvalidArgumentException('Every code point must be a Unicode scalar value.');
            }

            if ($point < 0x80) {
                $text .= chr($point);
            } elseif ($point < 0x800) {
                $text .= chr(0xC0 | ($point >> 6))
                    .chr(0x80 | ($point & 0x3F));
            } elseif ($point < 0x10000) {
                $text .= chr(0xE0 | ($point >> 12))
                    .chr(0x80 | (($point >> 6) & 0x3F))
                    .chr(0x80 | ($point & 0x3F));
            } else {
                $text .= chr(0xF0 | ($point >> 18))
                    .chr(0x80 | (($point >> 12) & 0x3F))
                    .chr(0x80 | (($point >> 6) & 0x3F))
                    .chr(0x80 | ($point & 0x3F));
            }
        }

        return $text;
    }

    public static function isScalar(mixed $point): bool
    {
        return is_int($point)
            && $point >= 0
            && $point <= 0x10FFFF
            && ($point < 0xD800 || $point > 0xDFFF);
    }

    public static function bidiClass(int $point): string
    {
        return self::rangeValue(UnicodeData::BIDI_RANGES, $point, 'L');
    }

    public static function joiningType(int $point): string
    {
        return self::rangeValue(UnicodeData::JOINING_RANGES, $point, 'U');
    }

    public static function mirrored(int $point): int
    {
        return UnicodeData::MIRRORING[$point] ?? $point;
    }

    /** @return array{int, string}|null */
    public static function pairedBracket(int $point): ?array
    {
        return UnicodeData::BRACKETS[$point] ?? null;
    }

    /** @param list<array{int, int, string}> $ranges */
    private static function rangeValue(array $ranges, int $point, string $default): string
    {
        $low = 0;
        $high = count($ranges) - 1;

        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            [$start, $end, $value] = $ranges[$middle];

            if ($point < $start) {
                $high = $middle - 1;
            } elseif ($point > $end) {
                $low = $middle + 1;
            } else {
                return $value;
            }
        }

        return $default;
    }
}
