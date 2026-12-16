<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Tests\Unit\Shaping;

use Hussein\Bidirection\Shaping\ArabicShaper;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ArabicShaperTest extends TestCase
{
    public function test_shapes_common_arabic_letters_in_logical_order(): void
    {
        self::assertSame("\u{FEB3}\u{FEFC}\u{FEE1}", ArabicShaper::shape('سلام'));
    }

    public function test_non_arabic_text_remains_unchanged(): void
    {
        self::assertSame('English 123', ArabicShaper::shape('English 123'));
    }

    public function test_transparent_marks_do_not_break_joining(): void
    {
        self::assertSame(
            "\u{FEB3}\u{064E}\u{FE90}",
            ArabicShaper::shape('سَب'),
        );
    }

    public function test_join_controls_force_or_block_joining(): void
    {
        self::assertSame(
            "\u{FE91}\u{200D}\u{FE90}",
            ArabicShaper::shape("ب\u{200D}ب"),
        );
        self::assertSame(
            "\u{FE8F}\u{200C}\u{FE8F}",
            ArabicShaper::shape("ب\u{200C}ب"),
        );
    }

    public function test_invalid_utf8_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ArabicShaper::shape("\x80");
    }
}
