#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hussein\Bidirection\Bidi;
use Hussein\Bidirection\Data\UnicodeData;
use Hussein\Bidirection\Enums\Direction;
use Hussein\Bidirection\Support\Unicode;

$projectRoot = dirname(__DIR__);
$directory = $projectRoot;
$autoloadFile = null;

while ($directory !== dirname($directory)) {
    $candidate = $directory.'/vendor/autoload.php';
    if (is_file($candidate)) {
        $autoloadFile = $candidate;
        break;
    }
    $directory = dirname($directory);
}

if ($autoloadFile === null) {
    fwrite(STDERR, "Composer autoloader not found. Run `composer install` in the package directory first.\n");
    exit(1);
}

require $autoloadFile;

/**
 * @return never
 */
function printHelp(): void
{
    $help = <<<'HELP'
Usage:
  php bin/bidi.php [options] "Arabic text"
  printf '%s' "Arabic text" | php bin/bidi.php [options]

Output modes:
  --display                  Print the original logical text unchanged
  --visual                   Print the UAX #9 visual-order result
  --analyze                  Print logical analysis and visual-to-logical index mapping
  --codepoints               Print logical and visual code-point sequences

Options:
  --direction=auto|rtl|ltr   Paragraph base direction (default: auto)
  -h, --help                 Show this help

Notes:
  --display and --visual are mutually exclusive.
  If neither is supplied, --display is used to avoid confusing terminal
  bidirectional rendering with the algorithm's visual-order output.
  --analyze prints code-point diagnostics; combine it with --visual to also
  print the visual-order text.
  --codepoints reports Unicode scalar values, not terminal glyph positions.

Examples:
  php bin/bidi.php --display --direction=auto "قال المتنبي: على قدر أهل العزم تأتي العزائم"
  php bin/bidi.php --visual --direction=auto "قال المتنبي: على قدر أهل العزم تأتي العزائم"
  php bin/bidi.php --analyze --direction=rtl "السعر 125.50 USD"
  php bin/bidi.php --visual --codepoints --direction=rtl "السعر (125.50) جنيه"
  printf '%s' "اللغة العربية جميلة" | php bin/bidi.php --display

HELP;

    fwrite(STDOUT, $help);
    exit(0);
}

$arguments = array_slice($argv, 1);
$direction = Direction::AUTO;
$showAnalysis = false;
$showCodePoints = false;
$outputMode = null;
$textArguments = [];

for ($index = 0, $argumentCount = count($arguments); $index < $argumentCount; $index++) {
    $argument = $arguments[$index];

    if ($argument === '--') {
        array_push($textArguments, ...array_slice($arguments, $index + 1));
        break;
    }

    if ($argument === '-h' || $argument === '--help') {
        printHelp();
    }

    if ($argument === '--analyze') {
        $showAnalysis = true;

        continue;
    }

    if ($argument === '--codepoints') {
        $showCodePoints = true;

        continue;
    }

    if ($argument === '--display' || $argument === '--visual') {
        $requestedMode = substr($argument, 2);

        if ($outputMode !== null && $outputMode !== $requestedMode) {
            fwrite(STDERR, "Use only one of --display or --visual.\n");
            exit(2);
        }

        $outputMode = $requestedMode;

        continue;
    }

    if ($argument === '--direction') {
        $value = $arguments[++$index] ?? null;
        if ($value === null) {
            fwrite(STDERR, "Missing value for --direction. Use auto, rtl, or ltr.\n");
            exit(2);
        }
    } elseif (str_starts_with($argument, '--direction=')) {
        $value = substr($argument, strlen('--direction='));
    } elseif (str_starts_with($argument, '-')) {
        fwrite(STDERR, "Unknown option: {$argument}\nRun `php bin/bidi.php --help` for usage.\n");
        exit(2);
    } else {
        $textArguments[] = $argument;

        continue;
    }

    try {
        $direction = Direction::from(strtolower($value));
    } catch (ValueError) {
        fwrite(STDERR, "Invalid direction: {$value}. Use auto, rtl, or ltr.\n");
        exit(2);
    }
}

if ($textArguments !== []) {
    $text = implode(' ', $textArguments);
} elseif (function_exists('stream_isatty') && ! stream_isatty(STDIN)) {
    $input = stream_get_contents(STDIN);
    if ($input === false) {
        fwrite(STDERR, "Unable to read text from standard input.\n");
        exit(1);
    }
    $text = $input;
} else {
    fwrite(STDERR, "No text provided. Pass text as an argument or pipe it through stdin.\n");
    fwrite(STDERR, "Run `php bin/bidi.php --help` for examples.\n");
    exit(2);
}

if ($text === '') {
    fwrite(STDERR, "Input text is empty.\n");
    exit(2);
}

$outputMode ??= 'display';

try {
    $analysis = Bidi::analyze($text, $direction);
} catch (Throwable $exception) {
    fwrite(STDERR, sprintf("BiDi processing failed: %s\n", $exception->getMessage()));
    exit(1);
}

fwrite(STDOUT, sprintf("Unicode data: %s\n", UnicodeData::VERSION));
fwrite(STDOUT, sprintf("Requested direction: %s\n", strtoupper($direction->value)));
fwrite(STDOUT, sprintf("Paragraph level(s): %s\n", implode(', ', array_values(array_unique($analysis->paragraphLevels)))));

if ($outputMode === 'display') {
    fwrite(STDOUT, "\nLogical text (unchanged):\n");
    fwrite(STDOUT, $text.(str_ends_with($text, "\n") ? '' : PHP_EOL));
} else {
    fwrite(STDOUT, "\nVisual-order text (UAX #9 result):\n");
    $visualText = Bidi::toVisual($text, $direction);
    fwrite(STDOUT, $visualText.(str_ends_with($visualText, "\n") ? '' : PHP_EOL));
}

if ($showCodePoints) {
    $visualCodePoints = Unicode::toCodePoints($analysis->visualText);

    fwrite(STDOUT, "\nLogical code points (input sequence):\n");
    fwrite(STDOUT, formatCodePoints($analysis->codePoints).PHP_EOL);
    fwrite(STDOUT, "Visual code points (output sequence):\n");
    fwrite(STDOUT, formatCodePoints($visualCodePoints).PHP_EOL);
    fwrite(STDOUT, "Visual-to-logical indices:\n");
    fwrite(STDOUT, implode(' ', $analysis->visualOrderIndices).PHP_EOL);
}

if ($showAnalysis) {
    fwrite(STDOUT, "\nCode-point analysis (logical input sequence):\n");
    fwrite(STDOUT, " INDEX  CODE POINT  CLASS  LEVEL  PARAGRAPH\n");

    foreach ($analysis->codePoints as $index => $codePoint) {
        $class = Unicode::bidiClass($codePoint);
        $level = $analysis->levels[$index];
        $paragraphLevel = $analysis->paragraphLevels[$index];

        fwrite(STDOUT, sprintf(
            "%6d  U+%04X   %-4s  %5d  %9d\n",
            $index,
            $codePoint,
            $class,
            $level,
            $paragraphLevel,
        ));
    }

    fwrite(STDOUT, "\nVisual-order mapping (after L1-L3 and X9 filtering):\n");
    fwrite(STDOUT, " VISUAL  LOGICAL  CODE POINT  CLASS  LEVEL\n");

    foreach ($analysis->visualOrderIndices as $visualIndex => $logicalIndex) {
        $codePoint = $analysis->codePoints[$logicalIndex];
        $class = Unicode::bidiClass($codePoint);
        $level = $analysis->levels[$logicalIndex];

        fwrite(STDOUT, sprintf(
            "%7d  %7d  U+%04X     %-4s  %5d\n",
            $visualIndex,
            $logicalIndex,
            $codePoint,
            $class,
            $level,
        ));
    }
}

/**
 * @param  list<int>  $codePoints
 */
function formatCodePoints(array $codePoints): string
{
    return implode(' ', array_map(
        static fn (int $point): string => sprintf('U+%04X', $point),
        $codePoints,
    ));
}
