<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Engine;

use Hussein\Bidirection\Enums\Direction;
use Hussein\Bidirection\Support\Unicode;
use Hussein\Bidirection\ValueObjects\BidiAnalysis;

/** Coordinates paragraph resolution and line-level visual reordering. */
final class UnicodeBidiEngine
{
    private readonly ParagraphResolver $paragraphResolver;

    private readonly LineReorderer $lineReorderer;

    public function __construct()
    {
        $this->paragraphResolver = new ParagraphResolver;
        $this->lineReorderer = new LineReorderer;
    }

    /** Convert complete logical text, including paragraph boundaries, to visual order. */
    public function toVisual(string $text, Direction $direction = Direction::AUTO): string
    {
        return $this->analyze($text, $direction)->visualText;
    }

    /** Analyze complete logical text without changing its logical code-point order. */
    public function analyze(string $text, Direction $direction = Direction::AUTO): BidiAnalysis
    {
        $codePoints = Unicode::toCodePoints($text);

        if ($codePoints === []) {
            return new BidiAnalysis([], [], [], '', []);
        }

        $originalTypes = [];
        foreach ($codePoints as $point) {
            $originalTypes[] = Unicode::bidiClass($point);
        }

        $resolvedLevels = [];
        $paragraphLevels = [];
        $visualParts = [];
        $visualOrderIndices = [];
        $start = 0;
        $count = count($codePoints);

        while ($start < $count) {
            $end = $start;

            while ($end < $count && $originalTypes[$end] !== 'B') {
                $end++;
            }

            $paragraph = array_slice($codePoints, $start, $end - $start);
            $paragraphTypes = array_slice($originalTypes, $start, $end - $start);
            [$levels, $paragraphLevel] = $this->paragraphResolver->resolve(
                $paragraph,
                $paragraphTypes,
                $direction,
            );

            foreach ($levels as $level) {
                $resolvedLevels[] = $level;
                $paragraphLevels[] = $paragraphLevel;
            }

            $visualLine = $this->lineReorderer->reorderResolvedLineWithIndices(
                $paragraph,
                $levels,
                $paragraphTypes,
                $paragraphLevel,
            );
            $visualParts[] = Unicode::fromCodePoints($visualLine['codePoints']);
            foreach ($visualLine['indices'] as $index) {
                $visualOrderIndices[] = $start + $index;
            }

            if ($end === $count) {
                break;
            }

            $separator = $codePoints[$end];
            $visualParts[] = Unicode::fromCodePoints([$separator]);
            $visualOrderIndices[] = $end;
            $resolvedLevels[] = $paragraphLevel;
            $paragraphLevels[] = $paragraphLevel;

            // CRLF is one paragraph boundary, though both code points are retained.
            if ($separator === 0x000D && ($codePoints[$end + 1] ?? null) === 0x000A) {
                $visualParts[] = "\n";
                $visualOrderIndices[] = $end + 1;
                $resolvedLevels[] = $paragraphLevel;
                $paragraphLevels[] = $paragraphLevel;
                $start = $end + 2;

                continue;
            }

            $start = $end + 1;
        }

        return new BidiAnalysis(
            $codePoints,
            $resolvedLevels,
            $paragraphLevels,
            implode('', $visualParts),
            $visualOrderIndices,
        );
    }

    /** Apply line-level reordering to a previously resolved line. */
    public function reorderLine(array $codePoints, array $levels, int $paragraphLevel): string
    {
        return $this->lineReorderer->reorderLine($codePoints, $levels, $paragraphLevel);
    }
}
