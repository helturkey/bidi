<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Shaping;

use Hussein\Bidirection\Support\Unicode;

/** Optional Arabic/Persian contextual shaping to Unicode Presentation Forms. */
final class ArabicShaper
{
    /** @var array<int, array{int, int, int, int}> isolated, final, initial, medial */
    private const FORMS = [
        0x0621 => [0xFE80, 0, 0, 0],
        0x0622 => [0xFE81, 0xFE82, 0, 0],
        0x0623 => [0xFE83, 0xFE84, 0, 0],
        0x0624 => [0xFE85, 0xFE86, 0, 0],
        0x0625 => [0xFE87, 0xFE88, 0, 0],
        0x0626 => [0xFE89, 0xFE8A, 0xFE8B, 0xFE8C],
        0x0627 => [0xFE8D, 0xFE8E, 0, 0],
        0x0628 => [0xFE8F, 0xFE90, 0xFE91, 0xFE92],
        0x0629 => [0xFE93, 0xFE94, 0, 0],
        0x062A => [0xFE95, 0xFE96, 0xFE97, 0xFE98],
        0x062B => [0xFE99, 0xFE9A, 0xFE9B, 0xFE9C],
        0x062C => [0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0],
        0x062D => [0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4],
        0x062E => [0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8],
        0x062F => [0xFEA9, 0xFEAA, 0, 0],
        0x0630 => [0xFEAB, 0xFEAC, 0, 0],
        0x0631 => [0xFEAD, 0xFEAE, 0, 0],
        0x0632 => [0xFEAF, 0xFEB0, 0, 0],
        0x0633 => [0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4],
        0x0634 => [0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8],
        0x0635 => [0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC],
        0x0636 => [0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0],
        0x0637 => [0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4],
        0x0638 => [0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8],
        0x0639 => [0xFEC9, 0xFECA, 0xFECB, 0xFECC],
        0x063A => [0xFECD, 0xFECE, 0xFECF, 0xFED0],
        0x0641 => [0xFED1, 0xFED2, 0xFED3, 0xFED4],
        0x0642 => [0xFED5, 0xFED6, 0xFED7, 0xFED8],
        0x0643 => [0xFED9, 0xFEDA, 0xFEDB, 0xFEDC],
        0x0644 => [0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0],
        0x0645 => [0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4],
        0x0646 => [0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8],
        0x0647 => [0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC],
        0x0648 => [0xFEED, 0xFEEE, 0, 0],
        0x0649 => [0xFEEF, 0xFEF0, 0xFBE8, 0xFBE9],
        0x064A => [0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4],
        0x0671 => [0xFB50, 0xFB51, 0, 0],
        0x067E => [0xFB56, 0xFB57, 0xFB58, 0xFB59],
        0x0686 => [0xFB7A, 0xFB7B, 0xFB7C, 0xFB7D],
        0x0698 => [0xFB8A, 0xFB8B, 0, 0],
        0x06A9 => [0xFB8E, 0xFB8F, 0xFB90, 0xFB91],
        0x06AF => [0xFB92, 0xFB93, 0xFB94, 0xFB95],
        0x06CC => [0xFBFC, 0xFBFD, 0xFBFE, 0xFBFF],
    ];

    /** @var array<int, int> alef code point => isolated lam-alef ligature */
    private const LAM_ALEF = [0x0622 => 0xFEF5, 0x0623 => 0xFEF7, 0x0625 => 0xFEF9, 0x0627 => 0xFEFB];

    private function __construct() {}

    /**
     * Shape supported Arabic and Persian letters in logical order.
     *
     * The result uses Unicode Presentation Forms and is intended only for
     * renderers that cannot perform Arabic script shaping themselves.
     */
    public static function shape(string $text): string
    {
        $points = Unicode::toCodePoints($text);
        $joiningTypes = [];
        foreach ($points as $point) {
            $joiningTypes[] = Unicode::joiningType($point);
        }

        $shaped = $points;
        $count = count($points);

        for ($index = 0; $index < $count; $index++) {
            $forms = self::FORMS[$points[$index]] ?? null;
            if ($forms === null) {
                continue;
            }

            $previous = self::neighborType($joiningTypes, $index, -1);
            $next = self::neighborType($joiningTypes, $index, 1);
            $currentType = $joiningTypes[$index];
            $joinsPrevious = $previous !== null
                && self::joinsForward($previous)
                && self::joinsBackward($currentType);
            $joinsNext = $next !== null
                && self::joinsForward($currentType)
                && self::joinsBackward($next);

            $formIndex = match (true) {
                $joinsPrevious && $joinsNext => 3,
                $joinsPrevious => 1,
                $joinsNext => 2,
                default => 0,
            };

            $shaped[$index] = $forms[$formIndex] !== 0
                ? $forms[$formIndex]
                : $forms[0];
        }

        return Unicode::fromCodePoints(self::joinLamAlef($points, $shaped));
    }

    /**
     * Replace each lam + alef pair with its ligature, keeping any harakat.
     *
     * @param  list<int>  $points
     * @param  list<int>  $shaped
     * @return list<int>
     */
    private static function joinLamAlef(array $points, array $shaped): array
    {
        foreach ($points as $index => $point) {
            if ($point !== 0x0644) {
                continue;
            }

            $next = $index + 1;
            while (isset($points[$next]) && (($points[$next] >= 0x064B && $points[$next] <= 0x065F) || $points[$next] === 0x0670)) {
                $next++;
            }

            $ligature = self::LAM_ALEF[$points[$next] ?? 0] ?? null;
            if ($ligature !== null) {
                // A medial lam joins the previous letter: use the final ligature.
                $shaped[$index] = $ligature + ($shaped[$index] === 0xFEE0 ? 1 : 0);
                unset($shaped[$next]);
            }
        }

        return array_values($shaped);
    }

    /** @param list<string> $joiningTypes */
    private static function neighborType(array $joiningTypes, int $index, int $step): ?string
    {
        $count = count($joiningTypes);

        for ($position = $index + $step; $position >= 0 && $position < $count; $position += $step) {
            $joiningType = $joiningTypes[$position];

            if ($joiningType === 'T') {
                continue;
            }

            return $joiningType === 'U' ? null : $joiningType;
        }

        return null;
    }

    private static function joinsBackward(string $joiningType): bool
    {
        return $joiningType === 'D' || $joiningType === 'R' || $joiningType === 'C';
    }

    private static function joinsForward(string $joiningType): bool
    {
        return $joiningType === 'D' || $joiningType === 'L' || $joiningType === 'C';
    }
}
