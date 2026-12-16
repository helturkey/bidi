<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Tests\Unit\Api;

use Hussein\Bidirection\Bidi;
use Hussein\Bidirection\Enums\Direction;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BidiTest extends TestCase
{
    public function test_ltr_text_remains_in_logical_order(): void
    {
        self::assertSame('hello world', self::reorderOnly('hello world'));
        self::assertSame('price 123.45 USD', self::reorderOnly('price 123.45 USD', Direction::RTL));
    }

    public function test_mixed_ltr_and_arabic_text_is_reordered(): void
    {
        self::assertSame('abc با', self::reorderOnly('abc اب', Direction::LTR));
    }

    public function test_rtl_paragraph_keeps_western_numbers_in_natural_order(): void
    {
        self::assertSame('123 رعسلا', self::reorderOnly('السعر 123', Direction::RTL));
    }

    public function test_analysis_exposes_visual_to_logical_index_mapping_for_mixed_arabic_text(): void
    {
        $analysis = Bidi::analyze('السعر 125.50 USD', Direction::RTL);

        self::assertSame('USD 125.50 رعسلا', $analysis->visualText);
        self::assertSame(
            [13, 14, 15, 12, 6, 7, 8, 9, 10, 11, 5, 4, 3, 2, 1, 0],
            $analysis->visualOrderIndices,
        );
    }

    public function test_auto_direction_uses_first_strong_character_outside_isolates(): void
    {
        self::assertSame('ABC رعسلا', self::reorderOnly('السعر ABC'));

        $analysis = Bidi::analyze("\u{2067}עברית\u{2069} English");
        self::assertSame(0, $analysis->paragraphLevels[0]);
    }

    public function test_paired_brackets_are_mirrored_in_rtl_paragraphs(): void
    {
        self::assertSame('(12) با', self::reorderOnly('اب (12)', Direction::RTL));
    }

    public function test_combining_marks_remain_after_their_rtl_base_character(): void
    {
        self::assertSame('سَ', self::reorderOnly('سَ', Direction::RTL));
        self::assertSame('سَّ', self::reorderOnly('سَّ', Direction::RTL));
    }

    public function test_isolate_controls_are_preserved(): void
    {
        $text = 'abc '."\u{2067}".'اب'."\u{2069}";
        $visual = self::reorderOnly($text, Direction::LTR);

        self::assertSame(1, substr_count($visual, "\u{2067}"));
        self::assertSame(1, substr_count($visual, "\u{2069}"));
        self::assertSame(1, preg_match('//u', $visual));
    }

    public function test_first_strong_isolate_uses_its_own_first_strong_character_and_skips_nested_isolates(): void
    {
        $text = 'A'."\u{2068}"."\u{2067}".'עברית'."\u{2069}".'abc'."\u{2069}";
        $analysis = Bidi::analyze($text, Direction::LTR);

        // The FSI sees the Latin text after the nested RTL isolate and therefore acts as LRI.
        self::assertSame(2, $analysis->levels[9]);
        self::assertSame(3, $analysis->levels[3]);
    }

    public function test_unmatched_isolate_contents_do_not_set_automatic_paragraph_direction(): void
    {
        $analysis = Bidi::analyze("\u{2067}עברית", Direction::AUTO);

        self::assertSame(0, $analysis->paragraphLevels[0]);
    }

    public function test_whole_european_terminator_sequences_resolve_with_adjacent_numbers(): void
    {
        self::assertSame([2, 2, 2, 2, 2], Bidi::analyze('123$$', Direction::RTL)->levels);
        self::assertSame([2, 2, 2, 2, 2], Bidi::analyze('$$123', Direction::RTL)->levels);
    }

    public function test_zero_width_join_controls_survive_visual_reordering(): void
    {
        self::assertSame(
            "ت\u{200D}ب",
            self::reorderOnly("ب\u{200D}ت", Direction::RTL),
        );
        self::assertSame(
            "ت\u{200C}ب",
            self::reorderOnly("ب\u{200C}ت", Direction::RTL),
        );
    }

    public function test_nested_isolates_beyond_the_explicit_level_limit_remain_well_formed(): void
    {
        $openIsolates = str_repeat("\u{2067}", 126);
        $closeIsolates = str_repeat("\u{2069}", 126);
        $analysis = Bidi::analyze($openIsolates.'A'.$closeIsolates, Direction::LTR);

        self::assertSame(3, strpos($analysis->visualText, 'A'));
        self::assertSame(126, substr_count($analysis->visualText, "\u{2067}"));
        self::assertSame(126, substr_count($analysis->visualText, "\u{2069}"));
        self::assertSame(126, $analysis->levels[126]);
        self::assertSame(0, $analysis->paragraphLevels[0]);
    }

    public function test_directional_overrides_affect_character_types(): void
    {
        self::assertSame('cba', self::reorderOnly("\u{202E}abc\u{202C}", Direction::LTR));
        self::assertSame('אבג', self::reorderOnly("\u{202D}אבג\u{202C}", Direction::LTR));
    }

    public function test_explicit_embedding_controls_are_removed_from_visual_output(): void
    {
        $text = 'a'."\u{202B}".'ب'."\u{202C}".'b';

        self::assertSame('aبb', self::reorderOnly($text, Direction::LTR));
    }

    public function test_analysis_retains_original_logical_code_points_and_resolved_levels(): void
    {
        $analysis = Bidi::analyze('abc اب', Direction::LTR);

        self::assertSame('abc اب', $analysis->logicalText());
        self::assertSame([0, 0, 0, 0, 1, 1], $analysis->levels);
        self::assertSame([0, 0, 0, 0, 0, 0], $analysis->paragraphLevels);
        self::assertSame('abc با', $analysis->visualText);
        self::assertCount($analysis->count(), $analysis->levels);
        self::assertCount($analysis->count(), $analysis->paragraphLevels);
    }

    public function test_analysis_assigns_elevated_levels_to_numbers_in_rtl_text(): void
    {
        $analysis = Bidi::analyze('السعر 123', Direction::RTL);

        self::assertSame([1, 1, 1, 1, 1, 1, 2, 2, 2], $analysis->levels);
        self::assertSame([1, 1, 1, 1, 1, 1, 1, 1, 1], $analysis->paragraphLevels);
        self::assertSame('123 رعسلا', $analysis->visualText);
    }

    public function test_paragraph_separators_are_preserved(): void
    {
        self::assertSame("hello\nملاع", self::reorderOnly("hello\nعالم"));
        self::assertSame("hello\r\nملاع", self::reorderOnly("hello\r\nعالم"));
    }

    public function test_reorder_line_uses_resolved_levels_and_mirrors_brackets(): void
    {
        self::assertSame('با', Bidi::reorderLine([0x0627, 0x0628], [1, 1], 1));
        self::assertSame(
            'abc (12)',
            Bidi::reorderLine(
                [0x0061, 0x0062, 0x0063, 0x0020, 0x0028, 0x0031, 0x0032, 0x0029],
                [0, 0, 0, 0, 1, 2, 2, 1],
                0,
            ),
        );
        self::assertSame(
            '(12)',
            Bidi::reorderLine([0x0028, 0x0031, 0x0032, 0x0029], [1, 2, 2, 1], 1),
        );
    }

    public function test_reorder_line_rejects_mismatched_arrays(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Bidi::reorderLine([0x0627, 0x0628], [1], 1);
    }

    public function test_reorder_line_normalizes_non_sequential_array_keys(): void
    {
        self::assertSame(
            'با',
            Bidi::reorderLine([10 => 0x0627, 20 => 0x0628], ['first' => 1, 'second' => 1], 1),
        );
    }

    public function test_reorder_line_rejects_non_integer_code_points(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Bidi::reorderLine(['0x0627'], [1], 1);
    }

    public function test_reorder_line_rejects_non_integer_levels(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Bidi::reorderLine([0x0627], ['1'], 1);
    }

    public function test_reorder_line_rejects_invalid_unicode_scalars(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Bidi::reorderLine([0xD800], [1], 1);
    }

    public function test_reorder_line_accepts_the_maximum_resolved_level(): void
    {
        self::assertSame('اA', Bidi::reorderLine([0x0041, 0x0627], [125, 126], 1));
    }

    public function test_reorder_line_rejects_out_of_range_levels(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Bidi::reorderLine([0x0627], [127], 1);
    }

    public function test_reorder_line_rejects_invalid_paragraph_level(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Bidi::reorderLine([0x0627], [1], 2);
    }

    public function test_invalid_utf8_sequences_are_rejected(): void
    {
        foreach (["\x80", "\xC0\xAF", "\xED\xA0\x80", "\xF4\x90\x80\x80", "\xE2\x82"] as $invalid) {
            try {
                self::reorderOnly($invalid, Direction::LTR);
                self::fail('Expected malformed UTF-8 to be rejected.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_supplementary_and_maximum_unicode_scalars_are_accepted(): void
    {
        self::assertSame('A🙂', self::reorderOnly('A🙂', Direction::LTR));
        self::assertIsString(self::reorderOnly("\u{10FFFF}"));
    }

    public function test_empty_string_and_empty_analysis_are_well_defined(): void
    {
        self::assertSame('', self::reorderOnly(''));

        $analysis = Bidi::analyze('');
        self::assertSame([], $analysis->codePoints);
        self::assertSame([], $analysis->levels);
        self::assertSame([], $analysis->paragraphLevels);
        self::assertSame('', $analysis->logicalText());
        self::assertSame('', $analysis->visualText);
    }

    public function test_mixed_text_always_produces_valid_utf8(): void
    {
        $samples = [
            'السعر ١٢٣٫٤٥ جنيهًا',
            'Price: السعر 125.50 USD',
            'ما بين (12) و34',
            'مقدمة '."\u{2067}".'ABC'."\u{2069}".' نهاية',
            "العربية\nEnglish\n123",
            'سلام',
            'اب (12)',
        ];

        foreach ($samples as $sample) {
            self::assertSame(1, preg_match('//u', self::reorderOnly($sample)));
        }
    }

    public function test_shapes_arabic_by_default(): void
    {
        self::assertSame("\u{FEE1}\u{FEFC}\u{FEB3}", Bidi::toVisual('سلام'));
    }

    /** Visual order without shaping, to test reordering on its own. */
    private static function reorderOnly(string $text, Direction $direction = Direction::AUTO): string
    {
        return Bidi::toVisual($text, $direction, shapeArabic: false);
    }
}
