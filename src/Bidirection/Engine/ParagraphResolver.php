<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Engine;

use Hussein\Bidirection\Enums\Direction;
use Hussein\Bidirection\Support\Unicode;

/**
 * Resolves paragraph embedding levels according to UAX #9 (X1-X8, BD, W, N, I).
 *
 * Line-specific L1 resets and L2 visual reordering are handled by LineReorderer.
 */
final class ParagraphResolver
{
    private const MAX_EXPLICIT_LEVEL = 125;

    private const MAX_BRACKET_DEPTH = 63;

    /** @var array<string, true> */
    private const EXPLICIT_CONTROLS = [
        'LRE' => true,
        'RLE' => true,
        'LRO' => true,
        'RLO' => true,
    ];

    /** @var array<string, true> */
    private const ISOLATE_INITIATORS = [
        'LRI' => true,
        'RLI' => true,
        'FSI' => true,
    ];

    /** @var array<string, true> */
    private const NEUTRAL_TYPES = [
        'B' => true,
        'S' => true,
        'WS' => true,
        'ON' => true,
        'LRI' => true,
        'RLI' => true,
        'FSI' => true,
        'PDI' => true,
    ];

    /**
     * Resolve paragraph embedding levels before line-specific L1 resets.
     *
     * @param  list<int>  $codePoints
     * @param  list<string>  $originalTypes
     * @return array{list<int>, int}
     */
    public function resolve(
        array $codePoints,
        array $originalTypes,
        Direction $requestedDirection,
    ): array {
        $paragraphLevel = match ($requestedDirection) {
            Direction::LTR => 0,
            Direction::RTL => 1,
            Direction::AUTO => self::firstStrong($originalTypes),
        };

        if ($codePoints === []) {
            return [[], $paragraphLevel];
        }

        [
            $points,
            $types,
            $levels,
            $originalIndexes,
            $matchingPdi,
            $allLevels,
        ] = $this->applyExplicitLevels($codePoints, $originalTypes, $paragraphLevel);

        if ($points === []) {
            return [$allLevels, $paragraphLevel];
        }

        $this->resolveIsolatingRunSequences(
            $points,
            $types,
            $levels,
            $originalIndexes,
            $matchingPdi,
            $paragraphLevel,
        );

        foreach ($originalIndexes as $index => $originalIndex) {
            $allLevels[$originalIndex] = $levels[$index];
        }

        return [$allLevels, $paragraphLevel];
    }

    /**
     * X1-X9: assign explicit levels, apply directional overrides, and remove X9 characters.
     *
     * @param  list<int>  $codePoints
     * @param  list<string>  $originalTypes
     * @return array{
     *     list<int>, list<string>, list<int>, list<int>, array<int, int>, list<int>
     * }
     */
    private function applyExplicitLevels(
        array $codePoints,
        array $originalTypes,
        int $paragraphLevel,
    ): array {
        $allLevels = array_fill(0, count($codePoints), $paragraphLevel);
        $inputTypes = $originalTypes;
        /** @var list<array{int, 'L'|'R'|null, bool, int|null}> $stack */
        $stack = [[$paragraphLevel, null, false, null]];
        $matchingPdi = self::findMatchingPdis($inputTypes);
        /** @var array<int, true> $removed */
        $removed = [];
        $overflowEmbedding = 0;
        $overflowIsolate = 0;
        $validIsolates = 0;

        foreach ($originalTypes as $index => $type) {
            $topIndex = count($stack) - 1;
            [$currentLevel, $override, $isolate] = $stack[$topIndex];
            $allLevels[$index] = $currentLevel;

            if (isset(self::EXPLICIT_CONTROLS[$type])) {
                $newLevel = $this->nextEmbeddingLevel($currentLevel, $type === 'RLE' || $type === 'RLO');

                if (
                    $newLevel <= self::MAX_EXPLICIT_LEVEL
                    && $overflowIsolate === 0
                    && $overflowEmbedding === 0
                ) {
                    $newOverride = match ($type) {
                        'LRO' => 'L',
                        'RLO' => 'R',
                        default => null,
                    };
                    $stack[] = [$newLevel, $newOverride, false, null];
                } elseif ($overflowIsolate === 0) {
                    $overflowEmbedding++;
                }

                $removed[$index] = true;

                continue;
            }

            if ($type === 'PDF') {
                if ($overflowIsolate === 0) {
                    if ($overflowEmbedding > 0) {
                        $overflowEmbedding--;
                    } elseif (count($stack) > 1 && ! $isolate) {
                        array_pop($stack);
                    }
                }

                $removed[$index] = true;

                continue;
            }

            if (isset(self::ISOLATE_INITIATORS[$type])) {
                if ($override !== null) {
                    $originalTypes[$index] = $override;
                }

                $isolateDirection = match ($type) {
                    'LRI' => 0,
                    'RLI' => 1,
                    'FSI' => self::firstStrongInIsolate($inputTypes, $index + 1),
                };
                $newLevel = $this->nextEmbeddingLevel($currentLevel, $isolateDirection === 1);

                if (
                    $newLevel <= self::MAX_EXPLICIT_LEVEL
                    && $overflowIsolate === 0
                    && $overflowEmbedding === 0
                ) {
                    $stack[] = [$newLevel, null, true, $index];
                    $validIsolates++;
                } else {
                    $overflowIsolate++;
                }

                continue;
            }

            if ($type === 'PDI') {
                if ($overflowIsolate > 0) {
                    $overflowIsolate--;
                } elseif ($validIsolates > 0) {
                    $overflowEmbedding = 0;

                    while (count($stack) > 1) {
                        $entry = array_pop($stack);
                        if ($entry[2] === true) {
                            break;
                        }
                    }

                    $validIsolates--;
                }

                $pdiStackEntry = $stack[count($stack) - 1];
                $allLevels[$index] = $pdiStackEntry[0];
                if ($pdiStackEntry[1] !== null) {
                    $originalTypes[$index] = $pdiStackEntry[1];
                }

                continue;
            }

            if ($override !== null && ! in_array($type, ['B', 'S', 'BN'], true)) {
                $originalTypes[$index] = $override;
            }
        }

        $points = [];
        $types = [];
        $levels = [];
        $originalIndexes = [];

        foreach ($codePoints as $index => $point) {
            if (isset($removed[$index]) || $originalTypes[$index] === 'BN') {
                continue;
            }

            $points[] = $point;
            $types[] = $originalTypes[$index];
            $levels[] = $allLevels[$index];
            $originalIndexes[] = $index;
        }

        return [$points, $types, $levels, $originalIndexes, $matchingPdi, $allLevels];
    }

    /**
     * @param  list<int>  $points
     * @param  array<int, string>  $types
     *
     * @param-out array<int, string> $types
     *
     * @param  array<int, int>  $levels
     *
     * @param-out array<int, int> $levels
     *
     * @param  list<int>  $originalIndexes
     * @param  array<int, int>  $matchingPdi
     */
    private function resolveIsolatingRunSequences(
        array $points,
        array &$types,
        array &$levels,
        array $originalIndexes,
        array $matchingPdi,
        int $paragraphLevel,
    ): void {
        // Normalize indexes before pairing these arrays with retained positions.
        $types = array_values($types);
        $levels = array_values($levels);

        $count = count($points);
        $runRanges = [];
        $runIds = array_fill(0, $count, 0);

        for ($start = 0; $start < $count;) {
            $end = $start + 1;
            while ($end < $count && $levels[$end] === $levels[$start]) {
                $end++;
            }

            $runId = count($runRanges);
            $runRanges[$runId] = [$start, $end];

            for ($index = $start; $index < $end; $index++) {
                $runIds[$index] = $runId;
            }

            $start = $end;
        }

        $retainedIndexByOriginal = [];
        foreach ($originalIndexes as $retainedIndex => $originalIndex) {
            $retainedIndexByOriginal[$originalIndex] = $retainedIndex;
        }

        $nextRun = [];
        $hasPreviousRun = [];

        foreach ($runRanges as $runId => [$start, $end]) {
            $lastRetainedIndex = $end - 1;
            $originalIndex = $originalIndexes[$lastRetainedIndex];
            $type = $types[$lastRetainedIndex];

            if (! isset(self::ISOLATE_INITIATORS[$type])) {
                continue;
            }

            $pdiOriginalIndex = $matchingPdi[$originalIndex] ?? null;
            if (! is_int($pdiOriginalIndex)) {
                continue;
            }

            $pdiRetainedIndex = $retainedIndexByOriginal[$pdiOriginalIndex] ?? null;
            if (! is_int($pdiRetainedIndex)) {
                continue;
            }

            $targetRun = $runIds[$pdiRetainedIndex];
            [$targetRunStart] = $runRanges[$targetRun];
            if (
                $pdiRetainedIndex !== $targetRunStart
                || $levels[$lastRetainedIndex] !== $levels[$pdiRetainedIndex]
            ) {
                continue;
            }

            $nextRun[$runId] = $targetRun;
            $hasPreviousRun[$targetRun] = true;
        }

        $initialLevels = $levels;
        $visited = [];

        foreach (array_keys($runRanges) as $runId) {
            if (isset($hasPreviousRun[$runId]) || isset($visited[$runId])) {
                continue;
            }

            $sequence = [];
            $currentRun = $runId;

            while (! isset($visited[$currentRun])) {
                $visited[$currentRun] = true;
                [$start, $end] = $runRanges[$currentRun];

                for ($index = $start; $index < $end; $index++) {
                    $sequence[] = $index;
                }

                if (! isset($nextRun[$currentRun])) {
                    break;
                }

                $currentRun = $nextRun[$currentRun];
            }

            $lastRetainedIndex = $sequence[count($sequence) - 1];
            $lastOriginalIndex = $originalIndexes[$lastRetainedIndex];
            $endsWithUnmatchedIsolate = isset(self::ISOLATE_INITIATORS[$types[$lastRetainedIndex]])
                && ! isset($matchingPdi[$lastOriginalIndex]);

            $this->resolveSequence(
                $sequence,
                $points,
                $types,
                $levels,
                $initialLevels,
                $paragraphLevel,
                $endsWithUnmatchedIsolate,
            );
        }

        // Every run is normally reached from a chain head. This handles any
        // malformed or defensive edge case without leaving unresolved levels.
        foreach (array_keys($runRanges) as $runId) {
            if (isset($visited[$runId])) {
                continue;
            }

            [$start, $end] = $runRanges[$runId];
            $sequence = range($start, $end - 1);
            $lastRetainedIndex = $sequence[count($sequence) - 1];
            $lastOriginalIndex = $originalIndexes[$lastRetainedIndex];
            $endsWithUnmatchedIsolate = isset(self::ISOLATE_INITIATORS[$types[$lastRetainedIndex]])
                && ! isset($matchingPdi[$lastOriginalIndex]);

            $this->resolveSequence(
                $sequence,
                $points,
                $types,
                $levels,
                $initialLevels,
                $paragraphLevel,
                $endsWithUnmatchedIsolate,
            );
        }
    }

    /**
     * @param  list<int>  $sequence
     * @param  list<int>  $points
     * @param  array<int, string>  $types
     * @param  array<int, int>  $levels
     * @param  list<int>  $initialLevels
     */
    private function resolveSequence(
        array $sequence,
        array $points,
        array &$types,
        array &$levels,
        array $initialLevels,
        int $paragraphLevel,
        bool $endsWithUnmatchedIsolate,
    ): void {
        if ($sequence === []) {
            return;
        }

        $sequencePoints = [];
        $sequenceTypes = [];
        $sequenceLevels = [];

        foreach ($sequence as $index) {
            $sequencePoints[] = $points[$index];
            $sequenceTypes[] = $types[$index];
            $sequenceLevels[] = $initialLevels[$index];
        }

        $firstIndex = $sequence[0];
        $lastIndex = $sequence[count($sequence) - 1];
        $previousLevel = $firstIndex > 0 ? $initialLevels[$firstIndex - 1] : $paragraphLevel;
        $nextLevel = ! $endsWithUnmatchedIsolate && $lastIndex + 1 < count($points)
            ? $initialLevels[$lastIndex + 1]
            : $paragraphLevel;
        $sos = self::directionOf(max($sequenceLevels[0], $previousLevel));
        $eos = self::directionOf(max($sequenceLevels[count($sequenceLevels) - 1], $nextLevel));
        $originalSequenceTypes = $sequenceTypes;

        self::resolveWeakTypes($sequenceTypes, $sos);
        self::resolvePairedBrackets(
            $sequencePoints,
            $originalSequenceTypes,
            $sequenceTypes,
            $sequenceLevels,
            $sos,
        );
        self::resolveNeutralTypes($sequenceTypes, $sequenceLevels, $sos, $eos);
        self::resolveImplicitLevels($sequenceTypes, $sequenceLevels);

        foreach ($sequence as $sequenceIndex => $originalIndex) {
            $types[$originalIndex] = $sequenceTypes[$sequenceIndex];
            $levels[$originalIndex] = $sequenceLevels[$sequenceIndex];
        }
    }

    /** @param array<int, string> $types */
    private static function resolveWeakTypes(array &$types, string $sos): void
    {
        // W1: NSM inherits the previous type, except after an isolate control.
        $previous = $sos;
        $isolateControls = ['LRI' => true, 'RLI' => true, 'FSI' => true, 'PDI' => true];

        foreach ($types as $index => $type) {
            if ($type === 'NSM') {
                $types[$index] = isset($isolateControls[$previous]) ? 'ON' : $previous;
            } else {
                $previous = $type;
            }
        }

        // W2: EN becomes AN when the preceding strong type is AL.
        $strong = $sos;
        foreach ($types as $index => $type) {
            if ($type === 'L' || $type === 'R' || $type === 'AL') {
                $strong = $type;
            } elseif ($type === 'EN' && $strong === 'AL') {
                $types[$index] = 'AN';
            }
        }

        // W3.
        foreach ($types as $index => $type) {
            if ($type === 'AL') {
                $types[$index] = 'R';
            }
        }

        // W4.
        for ($index = 1, $count = count($types) - 1; $index < $count; $index++) {
            $type = $types[$index];
            $before = $types[$index - 1];
            $after = $types[$index + 1];

            if ($type === 'ES' && $before === 'EN' && $after === 'EN') {
                $types[$index] = 'EN';
            } elseif (
                $type === 'CS'
                && $before === $after
                && ($before === 'EN' || $before === 'AN')
            ) {
                $types[$index] = $before;
            }
        }

        // W5: resolve each complete ET sequence, not just ET characters
        // directly adjacent to EN.
        for ($index = 0, $count = count($types); $index < $count;) {
            if ($types[$index] !== 'ET') {
                $index++;

                continue;
            }

            $start = $index;
            while ($index < $count && $types[$index] === 'ET') {
                $index++;
            }

            $beforeIsNumber = $start > 0 && $types[$start - 1] === 'EN';
            $afterIsNumber = $index < $count && $types[$index] === 'EN';

            if ($beforeIsNumber || $afterIsNumber) {
                for ($position = $start; $position < $index; $position++) {
                    $types[$position] = 'EN';
                }
            }
        }

        // W6.
        foreach ($types as $index => $type) {
            if ($type === 'ES' || $type === 'ET' || $type === 'CS') {
                $types[$index] = 'ON';
            }
        }

        // W7.
        $strong = $sos;
        foreach ($types as $index => $type) {
            if ($type === 'L' || $type === 'R') {
                $strong = $type;
            } elseif ($type === 'EN' && $strong === 'L') {
                $types[$index] = 'L';
            }
        }
    }

    /**
     * N0: identify bracket pairs first, then resolve them in opening-position order.
     *
     * @param  list<int>  $points
     * @param  list<string>  $originalTypes  Types after explicit processing, before W1.
     * @param  array<int, string>  $types  Working types after W1-W7; mutated in place.
     * @param  list<int>  $levels
     */
    private static function resolvePairedBrackets(
        array $points,
        array $originalTypes,
        array &$types,
        array $levels,
        string $sos,
    ): void {
        $openings = [];
        $pairs = [];

        foreach ($points as $index => $point) {
            if ($types[$index] !== 'ON') {
                continue;
            }

            $bracket = Unicode::pairedBracket($point);
            if ($bracket === null) {
                continue;
            }

            [$pairedPoint, $kind] = $bracket;

            if ($kind === 'o') {
                if (count($openings) === self::MAX_BRACKET_DEPTH) {
                    // BD16 specifies that bracket processing stops for this
                    // sequence if the fixed-size stack would overflow.
                    return;
                }

                $openings[] = [$index, $pairedPoint];

                continue;
            }

            for ($openingIndex = count($openings) - 1; $openingIndex >= 0; $openingIndex--) {
                $expectedPoint = $openings[$openingIndex][1];
                if (! self::arePairedBracketsEquivalent($expectedPoint, $point)) {
                    continue;
                }

                $pairs[] = [$openings[$openingIndex][0], $index];
                array_splice($openings, $openingIndex);
                break;
            }
        }

        usort($pairs, static fn (array $left, array $right): int => $left[0] <=> $right[0]);

        foreach ($pairs as [$open, $close]) {
            $embeddingDirection = self::directionOf($levels[$open]);
            $oppositeDirection = $embeddingDirection === 'L' ? 'R' : 'L';
            $hasEmbeddingDirection = false;
            $hasOppositeDirection = false;

            for ($position = $open + 1; $position < $close; $position++) {
                $strong = self::strongType($types[$position]);

                if ($strong === $embeddingDirection) {
                    $hasEmbeddingDirection = true;
                    break;
                }

                if ($strong === $oppositeDirection) {
                    $hasOppositeDirection = true;
                }
            }

            if ($hasEmbeddingDirection) {
                $resolvedDirection = $embeddingDirection;
            } elseif ($hasOppositeDirection) {
                $precedingStrong = $sos;

                for ($position = $open - 1; $position >= 0; $position--) {
                    $strong = self::strongType($types[$position]);
                    if ($strong !== null) {
                        $precedingStrong = $strong;
                        break;
                    }
                }

                $resolvedDirection = $precedingStrong === $oppositeDirection
                    ? $oppositeDirection
                    : $embeddingDirection;
            } else {
                continue;
            }

            $types[$open] = $resolvedDirection;
            $types[$close] = $resolvedDirection;

            // N0 also resolves NSMs immediately following either bracket
            // when the paired bracket characters become strong types.
            foreach ([$open, $close] as $bracketIndex) {
                for ($position = $bracketIndex + 1; $position < count($types); $position++) {
                    if ($originalTypes[$position] !== 'NSM') {
                        break;
                    }

                    $types[$position] = $resolvedDirection;
                }
            }
        }
    }

    private static function arePairedBracketsEquivalent(int $expected, int $actual): bool
    {
        return $expected === $actual
            || ($expected === 0x3009 && $actual === 0x232A)
            || ($expected === 0x232A && $actual === 0x3009);
    }

    /**
     * @param  array<int, string>  $types
     * @param  list<int>  $levels
     */
    private static function resolveNeutralTypes(
        array &$types,
        array $levels,
        string $sos,
        string $eos,
    ): void {
        $count = count($types);

        for ($index = 0; $index < $count;) {
            if (! isset(self::NEUTRAL_TYPES[$types[$index]])) {
                $index++;

                continue;
            }

            $start = $index;
            while ($index < $count && isset(self::NEUTRAL_TYPES[$types[$index]])) {
                $index++;
            }

            $before = $start > 0 ? self::strongType($types[$start - 1]) : $sos;
            $after = $index < $count ? self::strongType($types[$index]) : $eos;
            $before ??= $sos;
            $after ??= $eos;

            $resolvedDirection = $before === $after
                ? $before
                : self::directionOf($levels[$start]);

            for ($position = $start; $position < $index; $position++) {
                $types[$position] = $resolvedDirection;
            }
        }
    }

    /** @param list<string> $types
     * @param  list<int>  $levels
     */
    private static function resolveImplicitLevels(array $types, array &$levels): void
    {
        foreach ($levels as $index => $level) {
            if (($level & 1) === 0) {
                if ($types[$index] === 'R') {
                    $levels[$index]++;
                } elseif ($types[$index] === 'AN' || $types[$index] === 'EN') {
                    $levels[$index] += 2;
                }
            } elseif ($types[$index] === 'L' || $types[$index] === 'AN' || $types[$index] === 'EN') {
                $levels[$index]++;
            }
        }
    }

    /**
     * BD9: map every isolate initiator to its matching PDI, including isolates
     * that later overflow the explicit embedding-level limit.
     *
     * @param  list<string>  $types
     * @return array<int, int>
     */
    private static function findMatchingPdis(array $types): array
    {
        $stack = [];
        $matching = [];

        foreach ($types as $index => $type) {
            if (isset(self::ISOLATE_INITIATORS[$type])) {
                $stack[] = $index;

                continue;
            }

            if ($type === 'PDI' && $stack !== []) {
                $initiator = array_pop($stack);
                $matching[$initiator] = $index;
            }
        }

        return $matching;
    }

    private function nextEmbeddingLevel(int $currentLevel, bool $rtl): int
    {
        return $rtl
            ? (($currentLevel + 1) | 1)
            : (($currentLevel + 2) & ~1);
    }

    /**
     * P2: find the first strong character outside isolate contents.
     *
     * @param  list<string>  $types
     */
    private static function firstStrong(array $types): int
    {
        for ($index = 0, $count = count($types); $index < $count; $index++) {
            $type = $types[$index];

            if (isset(self::ISOLATE_INITIATORS[$type])) {
                $index = self::skipIsolate($types, $index);

                continue;
            }

            if ($type === 'L') {
                return 0;
            }
            if ($type === 'R' || $type === 'AL') {
                return 1;
            }
        }

        return 0;
    }

    /** FSI: the first strong character inside this isolate, ignoring nested isolates.
     * @param  list<string>  $types
     */
    private static function firstStrongInIsolate(array $types, int $start): int
    {
        $count = count($types);

        for ($index = $start; $index < $count; $index++) {
            $type = $types[$index];

            if ($type === 'PDI') {
                break;
            }

            if (isset(self::ISOLATE_INITIATORS[$type])) {
                $index = self::skipIsolate($types, $index);

                continue;
            }

            if ($type === 'L') {
                return 0;
            }
            if ($type === 'R' || $type === 'AL') {
                return 1;
            }
        }

        return 0;
    }

    /** Return the index of the PDI matching this initiator, or the final index if unmatched.
     * @param  list<string>  $types
     */
    private static function skipIsolate(array $types, int $initiatorIndex): int
    {
        $depth = 1;
        $count = count($types);

        for ($index = $initiatorIndex + 1; $index < $count; $index++) {
            $type = $types[$index];

            if (isset(self::ISOLATE_INITIATORS[$type])) {
                $depth++;
            } elseif ($type === 'PDI' && --$depth === 0) {
                return $index;
            }
        }

        return $count - 1;
    }

    private static function directionOf(int $level): string
    {
        return ($level & 1) === 0 ? 'L' : 'R';
    }

    private static function strongType(string $type): ?string
    {
        if ($type === 'L' || $type === 'R') {
            return $type;
        }

        if ($type === 'EN' || $type === 'AN') {
            return 'R';
        }

        return null;
    }
}
