<?php

declare(strict_types=1);

namespace Hussein\Bidirection;

use Hussein\Bidirection\Engine\UnicodeBidiEngine;
use Hussein\Bidirection\Enums\Direction;
use Hussein\Bidirection\Shaping\ArabicShaper;
use Hussein\Bidirection\ValueObjects\BidiAnalysis;

/** Public API for Unicode Bidirectional Algorithm processing. */
final class Bidi
{
    private function __construct() {}

    /** Convert complete logical text, including paragraph boundaries, to visual order. */
    public static function toVisual(
        string $text,
        Direction $direction = Direction::AUTO,
        bool $shapeArabic = true,
    ): string {
        // Shape in logical order, where each letter's neighbours are known.
        if ($shapeArabic) {
            $text = ArabicShaper::shape($text);
        }

        return (new UnicodeBidiEngine)->toVisual($text, $direction);
    }

    /** Analyze complete logical text without changing its logical code-point order. */
    public static function analyze(string $text, Direction $direction = Direction::AUTO): BidiAnalysis
    {
        return (new UnicodeBidiEngine)->analyze($text, $direction);
    }

    /**
     * Reorder a single already-resolved line.
     *
     * The code points and levels must describe the same logical line. Pass the
     * paragraph level returned by analysis for that line's paragraph.
     *
     * @param  array<array-key, mixed>  $codePoints
     * @param  array<array-key, mixed>  $levels
     */
    public static function reorderLine(array $codePoints, array $levels, int $paragraphLevel): string
    {
        return (new UnicodeBidiEngine)->reorderLine($codePoints, $levels, $paragraphLevel);
    }
}
