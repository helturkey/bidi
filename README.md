# BiDi for PHP

A dependency-free PHP implementation of the Unicode Bidirectional Algorithm (UAX #9), with optional Arabic/Persian contextual shaping as a separate utility.

تنفيذ مستقل لخوارزمية Unicode BiDi (UAX #9) بلغة PHP دون تبعيات تشغيلية، مع أداة اختيارية ومنفصلة لتشكيل الحروف العربية والفارسية.

## Important / تنبيه مهم

Browsers, HTML, and modern text engines already implement bidirectional rendering and Arabic shaping. Do not convert text to visual order or presentation forms before displaying it in those environments; doing so can produce double-reordering or incorrect shaping.

المتصفحات وHTML ومحركات النصوص الحديثة تنفذ خوارزمية الاتجاهين وتشكيل العربية تلقائيًا. لا تحوّل النص إلى الترتيب المرئي أو إلى Presentation Forms قبل عرضه فيها، حتى لا يحدث انعكاس مزدوج أو تشكيل غير صحيح.

## Requirements / المتطلبات

- PHP 8.2 or later.
- Composer for installation.
- No required PHP extensions and no runtime Composer dependencies.

## Installation / التثبيت

```sh
composer require helturkey/bidi
```

## Quick start / البدء السريع

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Hussein\Bidirection\Bidi;
use Hussein\Bidirection\Enums\Direction;

$logical = 'Price: 125.50 USD — السعر';

// Use visual conversion only for a renderer without native BiDi support.
$visual = Bidi::toVisual($logical);

// Force the paragraph direction when the output format requires it.
$rtl = Bidi::toVisual('نص عربي', Direction::RTL);
$ltr = Bidi::toVisual('English text', Direction::LTR);
```

`Bidi::toVisual()` accepts one complete logical text string. It handles paragraph boundaries in the supplied string. Do not split one mixed-direction paragraph into display lines before resolving it: the resolved embedding levels can depend on the complete paragraph.

### Test real Arabic text from the console

The package includes a small CLI runner for trying real-world text without writing a PHP file. From the package root, install the development autoloader once:

```sh
composer install
```

Pass the text as a quoted argument and choose the paragraph direction:

```sh
php bin/bidi.php --direction=rtl 'السعر 125.50 USD — شامل الضريبة'
php bin/bidi.php --direction=auto 'قال المتنبي: على قدر أهل العزم تأتي العزائم'
php bin/bidi.php --direction=ltr 'Order رقم 125 جاهز للاستلام'
```

Read text from a file or pipe it through standard input:

```sh
cat arabic-sample.txt | php bin/bidi.php --direction=auto
printf '%s' 'اللغة العربية جميلة' | php bin/bidi.php --direction=rtl
```

Inspect resolved levels and the exact Unicode sequence when debugging:

```sh
php bin/bidi.php --direction=rtl --analyze --codepoints 'السعر (125.50) جنيه'
```

`--analyze` prints each input code point, its original bidi class, its resolved embedding level, and its paragraph level. `--codepoints` prints both the logical input sequence and the resulting visual sequence as `U+XXXX` values. The code-point sequence is the reliable way to inspect the algorithm: a terminal may apply its own bidirectional rendering when displaying the output string, making the visual line look reordered again. The CLI does not apply Arabic shaping; test BiDi ordering separately from glyph shaping.

### Paragraph analysis and line reordering

Analyze the complete logical paragraph first when the rendering target chooses its own line boundaries:

```php
$analysis = Bidi::analyze($logical, Direction::AUTO);

// Map each renderer line to matching code-point and level slices.
$visualLine = Bidi::reorderLine($lineCodePoints, $lineLevels, $paragraphLevel);
```

`Hussein\Bidirection\ValueObjects\BidiAnalysis` exposes:

- `codePoints`: original logical code points, including directional formatting controls.
- `levels`: resolved embedding levels in logical code-point order, before line-specific L1 resets.
- `paragraphLevels`: paragraph embedding level for each original code point.
- `visualText`: visual order when the complete paragraph is treated as one line.
- `visualOrderIndices`: original logical code-point indexes in visual order. Characters removed by X9 are omitted; mirrored characters retain the index of their source character.
- `logicalText()`, `count()`, and `paragraphLevelAt()`.

Code-point indexes are not UTF-8 byte offsets. `reorderLine()` applies line-specific L1 resets, L2 reordering, and mirrored-character substitution to the supplied line. The caller is responsible for mapping line boundaries to code-point indexes.

### Optional Arabic shaping

Arabic shaping is deliberately separate from BiDi processing. It is not enabled implicitly by `Bidi::toVisual()`:

```php
use Hussein\Bidirection\Shaping\ArabicShaper;

$shapedText = ArabicShaper::shape('سلام');
```

`ArabicShaper` maps a supported set of Arabic and Persian letters to Unicode Presentation Forms. It is a compatibility helper for a plain Arabic string or an already-isolated directional run when the renderer cannot shape Arabic itself. It is not an OpenType shaping engine, does not implement full GSUB/GPOS behavior, does not resolve BiDi level-run boundaries, and does not cover every cursive script. Do not use it as a shaping stage for arbitrary mixed-direction text: UAX #9 shaping belongs after implicit-level resolution and is limited to a level run. Keep the original logical text as the canonical stored value.

## Console testing

The package includes `bin/bidi.php` for testing real text from a terminal. Install the development dependencies first:

```sh
composer install
```

The CLI defaults to `--display`, which prints the original logical input unchanged. This is intentional: terminals and terminal emulators may apply their own bidirectional rendering, so printing a reordered string can make the algorithm's output look reversed a second time.

```sh
# Print the original input; let the terminal render it.
php bin/bidi.php --display --direction=auto "قال المتنبي: على قدر أهل العزم تأتي العزائم"

# Print the code-point sequence reordered by the BiDi engine.
php bin/bidi.php --visual --direction=auto "قال المتنبي: على قدر أهل العزم تأتي العزائم"

# Inspect bidi classes and resolved embedding levels without relying on glyph display.
php bin/bidi.php --analyze --direction=rtl "السعر 125.50 USD"

# Print logical and visual Unicode scalar sequences.
php bin/bidi.php --visual --codepoints --direction=rtl "السعر (125.50) جنيه"

# Read input from a file or a pipe.
cat arabic-sample.txt | php bin/bidi.php --display --direction=auto
```

`--display` and `--visual` are mutually exclusive. `--analyze` can be combined with either mode; it prints the logical analysis table and a second visual-to-logical mapping table. The latter shows each visual position, its source index in the logical input, original code point, bidi class, and resolved level. `--codepoints` prints Unicode scalar values in logical and visual output order, plus the visual-to-logical index sequence. These are code-point sequences, not terminal glyph positions.

## Package structure

The source is organized by responsibility:

- `Bidi.php`: small public facade.
- `Enums/Direction.php`: paragraph direction (`AUTO`, `LTR`, `RTL`).
- `ValueObjects/BidiAnalysis.php`: immutable analysis result.
- `Engine/ParagraphResolver.php`: paragraph-level UAX #9 resolution.
- `Engine/LineReorderer.php`: line-level resets, reordering, combining-mark order, and mirroring.
- `Engine/UnicodeBidiEngine.php`: coordinates paragraph and line processing.
- `Shaping/ArabicShaper.php`: optional Arabic/Persian presentation-form shaping.
- `Data/UnicodeData.php` and `Support/Unicode.php`: generated properties and Unicode helpers.

Tests mirror these responsibilities under `tests/Unit/`, and the Unicode table generator is under `tools/unicode/`.

## Unicode data and algorithm

The engine uses generated Unicode Character Database 18.0.0 tables for bidirectional classes, joining types, mirroring, and paired brackets. The reproducible generator is `tools/unicode/generate-unicode-data.php`. Unicode data attribution and terms are documented in [UNICODE-LICENSE.md](UNICODE-LICENSE.md).

The engine separates paragraph-level resolution from line-level reordering and handles isolating run sequences before weak, bracket, neutral, and implicit-level resolution. It applies L1 and L2 for the supplied line and mirrored-character substitution after reordering. Zero-width joiner and non-joiner controls are retained in visual output; for shaping-sensitive mixed-direction text, preserve the logical source and let a native or full script-shaping renderer use its original adjacency information.

**Conformance status:** focused project tests are not a substitute for the official UAX #9 conformance suites. Full conformance against the Unicode 18.0.0 `BidiTest.txt` and `BidiCharacterTest.txt` datasets has not yet been established. Do not treat this package as fully conformant until those suites are integrated and pass. See [CONFORMANCE.md](CONFORMANCE.md).

Known boundaries:

- No line-breaking algorithm or automatic layout engine is included. Callers must establish line boundaries before invoking `reorderLine()`.
- L3 restores the base-then-mark code-point order for right-to-left combining sequences; it does not perform glyph positioning or shaping.
- Arabic shaping remains a limited, optional presentation-form mapper rather than a full script-shaping system.
- Visual-order conversion is for output targets without native BiDi support. Prefer native rendering where available.

## Development and tests / التطوير والاختبارات

```sh
composer install
composer validate --strict
composer test
composer analyse
composer format
composer audit
```

The test suite covers public API behavior, mixed-direction examples, formatting controls and isolates, line reordering, input validation, Arabic shaping, and generated Unicode data integrity.

## Source

This package originated in work for [موسوعة الشعراء](https://poetspedia.com) and is maintained as an independent PHP library.

## Source:
This package started as part of the core behind [موسوعة الشعراء](https://poetspedia.com), then became open source to help Arabic poetry developers, researchers, and linguists.

## License

The PHP implementation is MIT-licensed. Generated property tables derive from the Unicode Character Database; see [UNICODE-LICENSE.md](UNICODE-LICENSE.md) for attribution and terms.
