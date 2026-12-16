<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Engine;

use Hussein\Bidirection\Support\Unicode;
use InvalidArgumentException;

/** Applies line-specific UAX #9 rules (L1-L3), visual reordering, and mirroring. */
final class LineReorderer
{
    /** @var array<string, true> */
    private const EXPLICIT_CONTROLS = [
        'LRE' => true,
        'RLE' => true,
        'LRO' => true,
        'RLO' => true,
    ];

    /**
     * Apply line-level L1 reset, L2 reordering, and character mirroring.
     *
     * The input arrays are normalized to positional lists before processing.
     *
     * @param  array<array-key, mixed>  $codePoints
     * @param  array<array-key, mixed>  $levels
     */
    public function reorderLine(array $codePoints, array $levels, int $paragraphLevel): string
    {
        if (count($codePoints) !== count($levels)) {
            throw new InvalidArgumentException('Code points and embedding levels must have equal lengths.');
        }

        if ($paragraphLevel !== 0 && $paragraphLevel !== 1) {
            throw new InvalidArgumentException('Paragraph level must be 0 or 1.');
        }

        $codePoints = array_values($codePoints);
        $levels = array_values($levels);
        $validatedCodePoints = [];
        $validatedLevels = [];
        $types = [];

        foreach ($codePoints as $index => $point) {
            if (! is_int($point) || ! Unicode::isScalar($point)) {
                throw new InvalidArgumentException('Every code point must be a Unicode scalar value.');
            }

            $level = $levels[$index] ?? null;
            if (! is_int($level) || $level < 0 || $level > 126) {
                throw new InvalidArgumentException('Every resolved embedding level must be between 0 and 126.');
            }

            $validatedCodePoints[] = $point;
            $validatedLevels[] = $level;
            $types[] = Unicode::bidiClass($point);
        }

        return $this->reorderResolvedLine(
            $validatedCodePoints,
            $validatedLevels,
            $types,
            $paragraphLevel,
        );
    }

    /**
     * Reorder a resolved line using its original bidi classes.
     *
     * @param  list<int>  $codePoints
     * @param  list<int>  $levels
     * @param  list<string>  $originalTypes
     */
    public function reorderResolvedLine(
        array $codePoints,
        array $levels,
        array $originalTypes,
        int $paragraphLevel,
    ): string {
        return Unicode::fromCodePoints($this->reorderResolvedLineWithIndices(
            $codePoints,
            $levels,
            $originalTypes,
            $paragraphLevel,
        )['codePoints']);
    }

    /**
     * Return visual code points and their source indices in the original logical line.
     * Indices omit X9-removed formatting characters and remain attached to mirrored characters.
     *
     * @param  list<int>  $codePoints
     * @param  list<int>  $levels
     * @param  list<string>  $originalTypes
     * @return array{codePoints: list<int>, indices: list<int>}
     */
    public function reorderResolvedLineWithIndices(
        array $codePoints,
        array $levels,
        array $originalTypes,
        int $paragraphLevel,
    ): array {
        $points = [];
        $lineLevels = [];
        $types = [];
        $indices = [];

        foreach ($codePoints as $index => $point) {
            $type = $originalTypes[$index];
            $isJoinControl = $point === 0x200C || $point === 0x200D;
            if ($this->isRemovedByX9($type) && ! $isJoinControl) {
                continue;
            }

            $points[] = $point;
            $lineLevels[] = $levels[$index];
            $types[] = $type;
            $indices[] = $index;
        }

        if ($points === []) {
            return ['codePoints' => [], 'indices' => []];
        }

        $this->resetLineLevels($lineLevels, $types, $paragraphLevel);
        self::reorderPairs($points, $lineLevels, $types, $paragraphLevel, $indices);
        self::restoreCombiningMarkOrder($points, $lineLevels, $types, $indices);

        foreach ($points as $index => $point) {
            if (($lineLevels[$index] & 1) === 1) {
                $points[$index] = Unicode::mirrored($point);
            }
        }

        return ['codePoints' => $points, 'indices' => $indices];
    }

    /**
     * @param  array<int, int>  $levels
     * @param  list<string>  $types
     */
    private static function resetLineLevels(array &$levels, array $types, int $paragraphLevel): void
    {
        $last = count($types) - 1;

        // L1.4: reset trailing whitespace and isolate formatting characters.
        while ($last >= 0 && self::isL1Resettable($types[$last])) {
            $levels[$last] = $paragraphLevel;
            $last--;
        }

        // L1.1-L1.3: reset separators and preceding whitespace/isolate controls.
        foreach ($types as $index => $type) {
            if ($type !== 'S' && $type !== 'B') {
                continue;
            }

            $levels[$index] = $paragraphLevel;
            for ($position = $index - 1; $position >= 0; $position--) {
                if (! self::isL1Resettable($types[$position])) {
                    break;
                }
                $levels[$position] = $paragraphLevel;
            }
        }
    }

    private static function isL1Resettable(string $type): bool
    {
        return $type === 'WS'
            || $type === 'BN'
            || $type === 'FSI'
            || $type === 'LRI'
            || $type === 'RLI'
            || $type === 'PDI';
    }

    /**
     * L3: restore the expected base-then-mark order for combining marks
     * attached to right-to-left characters after L2 has reversed the run.
     *
     * @param  array<int, int>  $points
     * @param  array<int, int>  $levels
     * @param  array<int, string>  $types
     */
    private static function restoreCombiningMarkOrder(array &$points, array &$levels, array &$types, array &$indices): void
    {
        $count = count($points);

        for ($index = 0; $index < $count;) {
            $level = $levels[$index];
            if (($level & 1) === 0 || $types[$index] !== 'NSM') {
                $index++;

                continue;
            }

            $start = $index;
            while (
                $index < $count
                && $levels[$index] === $level
                && $types[$index] === 'NSM'
            ) {
                $index++;
            }

            // The marks must be immediately before their base in visual order.
            if ($index >= $count || $levels[$index] !== $level) {
                continue;
            }

            $left = $start;
            $right = $index;

            while ($left < $right) {
                [$points[$left], $points[$right]] = [$points[$right], $points[$left]];
                [$levels[$left], $levels[$right]] = [$levels[$right], $levels[$left]];
                [$types[$left], $types[$right]] = [$types[$right], $types[$left]];
                [$indices[$left], $indices[$right]] = [$indices[$right], $indices[$left]];
                $left++;
                $right--;
            }

            $index++;
        }
    }

    private function isRemovedByX9(string $type): bool
    {
        return $type === 'BN' || $type === 'PDF' || isset(self::EXPLICIT_CONTROLS[$type]);
    }

    /**
     * @param  array<int, int>  $points
     * @param  array<int, int>  $levels
     * @param  array<int, string>  $types
     */
    private static function reorderPairs(array &$points, array &$levels, array &$types, int $paragraphLevel, array &$indices): void
    {
        $maximumLevel = $paragraphLevel;
        $minimumOddLevel = null;

        foreach ($levels as $level) {
            if ($level > $maximumLevel) {
                $maximumLevel = $level;
            }
            if (($level & 1) === 1 && ($minimumOddLevel === null || $level < $minimumOddLevel)) {
                $minimumOddLevel = $level;
            }
        }

        if ($minimumOddLevel === null) {
            return;
        }
        $count = count($points);

        // L2: reverse contiguous spans in place, avoiding temporary array copies.
        for ($level = $maximumLevel; $level >= $minimumOddLevel; $level--) {
            for ($index = 0; $index < $count;) {
                if ($levels[$index] < $level) {
                    $index++;

                    continue;
                }

                $start = $index;
                while ($index < $count && $levels[$index] >= $level) {
                    $index++;
                }

                $left = $start;
                $right = $index - 1;

                while ($left < $right) {
                    [$points[$left], $points[$right]] = [$points[$right], $points[$left]];
                    [$levels[$left], $levels[$right]] = [$levels[$right], $levels[$left]];
                    [$types[$left], $types[$right]] = [$types[$right], $types[$left]];
                    [$indices[$left], $indices[$right]] = [$indices[$right], $indices[$left]];
                    $left++;
                    $right--;
                }
            }
        }
    }
}
