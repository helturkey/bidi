<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Tests\Unit\Data;

use Hussein\Bidirection\Data\UnicodeData;
use PHPUnit\Framework\TestCase;

final class UnicodeDataTest extends TestCase
{
    public function test_unicode_data_version_is_pinned(): void
    {
        self::assertSame('18.0.0', UnicodeData::VERSION);
    }

    public function test_property_ranges_are_sorted_non_overlapping_and_within_unicode_range(): void
    {
        foreach ([
            UnicodeData::BIDI_RANGES,
            UnicodeData::JOINING_RANGES,
        ] as $ranges) {
            $previousEnd = -1;

            foreach ($ranges as [$start, $end, $property]) {
                self::assertGreaterThanOrEqual(0, $start);
                self::assertLessThanOrEqual(0x10FFFF, $end);
                self::assertGreaterThanOrEqual($start, $end);
                self::assertGreaterThan($previousEnd, $start);
                self::assertNotSame('', $property);
                $previousEnd = $end;
            }
        }
    }

    public function test_generated_tables_contain_expected_latin_and_arabic_properties(): void
    {
        self::assertSame('L', self::propertyAt(UnicodeData::BIDI_RANGES, 0x0041, 'L'));
        self::assertSame('AL', self::propertyAt(UnicodeData::BIDI_RANGES, 0x0627, 'L'));
        self::assertSame('R', self::propertyAt(UnicodeData::JOINING_RANGES, 0x0627, 'U'));
        self::assertSame('D', self::propertyAt(UnicodeData::JOINING_RANGES, 0x0628, 'U'));
    }

    public function test_mirroring_and_bracket_tables_contain_valid_scalars(): void
    {
        foreach (UnicodeData::MIRRORING as $source => $target) {
            self::assertScalar($source);
            self::assertScalar($target);
        }

        foreach (UnicodeData::BRACKETS as $source => [$target, $kind]) {
            self::assertScalar($source);
            self::assertScalar($target);
            self::assertContains($kind, ['o', 'c']);
        }
    }

    /**
     * @param  list<array{int, int, string}>  $ranges
     */
    private static function propertyAt(array $ranges, int $codePoint, string $default): string
    {
        $low = 0;
        $high = count($ranges) - 1;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            [$start, $end, $property] = $ranges[$middle];

            if ($codePoint < $start) {
                $high = $middle - 1;
            } elseif ($codePoint > $end) {
                $low = $middle + 1;
            } else {
                return $property;
            }
        }

        return $default;
    }

    private static function assertScalar(int $codePoint): void
    {
        self::assertGreaterThanOrEqual(0, $codePoint);
        self::assertLessThanOrEqual(0x10FFFF, $codePoint);
        self::assertFalse($codePoint >= 0xD800 && $codePoint <= 0xDFFF);
    }
}
