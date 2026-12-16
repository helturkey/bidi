<?php

declare(strict_types=1);

namespace Hussein\Bidirection\ValueObjects;

use Hussein\Bidirection\Support\Unicode;
use InvalidArgumentException;
use OutOfBoundsException;

/** Immutable BiDi result. Arrays remain in the original logical code-point order. */
final readonly class BidiAnalysis
{
    /**
     * @param  list<int>  $codePoints  Original logical code points, including formatting controls.
     * @param  list<int>  $levels  Resolved embedding levels before line-specific L1 resets.
     * @param  list<int>  $paragraphLevels  Paragraph embedding level for each original code point.
     * @param  list<int>  $visualOrderIndices  Original logical indices in visual order; X9-removed controls are omitted.
     */
    public function __construct(
        public array $codePoints,
        public array $levels,
        public array $paragraphLevels,
        public string $visualText = '',
        public array $visualOrderIndices = [],
    ) {
        $count = count($codePoints);

        if (count($levels) !== $count || count($paragraphLevels) !== $count) {
            throw new InvalidArgumentException(
                'Code points, embedding levels, and paragraph levels must have equal lengths.'
            );
        }
    }

    public function count(): int
    {
        return count($this->codePoints);
    }

    public function logicalText(): string
    {
        return Unicode::fromCodePoints($this->codePoints);
    }

    public function paragraphLevelAt(int $index): int
    {
        if (! array_key_exists($index, $this->paragraphLevels)) {
            throw new OutOfBoundsException('No paragraph level exists at this code-point index.');
        }

        return $this->paragraphLevels[$index];
    }
}
