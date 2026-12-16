# Unicode conformance and data provenance

## Engine

The package contains a pure-PHP implementation of the Unicode Bidirectional Algorithm (UAX #9). It uses generated Unicode Character Database 18.0.0 property tables for bidirectional classes, joining types, mirroring, and paired brackets.

The implementation separates paragraph-level processing (`Engine/ParagraphResolver.php`) from line-level reordering (`Engine/LineReorderer.php`), coordinated by `Engine/UnicodeBidiEngine.php`. Paragraph processing determines the paragraph direction, applies explicit levels and overrides, removes X9 characters from the working sequence, builds isolating run sequences, and resolves weak, paired-bracket, neutral, and implicit levels. Line processing applies L1 resets, L2 reordering, L3 combining-mark order restoration, and mirrored-character substitution.

## Validation status

The focused regression suite exercises representative mixed Arabic/Latin text, European and Arabic-Indic digits, brackets, isolates (including depth overflow), explicit formatting controls, retained join controls, line reordering, malformed UTF-8, and generated-data integrity.

**Full conformance has not been established.** The official Unicode 18.0.0 `BidiTest.txt` and `BidiCharacterTest.txt` suites are not yet integrated into the automated test suite. Do not claim complete UAX #9 conformance until both official suites have been run and pass.

Official references and test data:

- UAX #9: https://www.unicode.org/reports/tr9/
- BidiTest.txt: https://www.unicode.org/Public/18.0.0/ucd/BidiTest.txt
- BidiCharacterTest.txt: https://www.unicode.org/Public/18.0.0/ucd/BidiCharacterTest.txt

## Arabic shaping

`Hussein\Bidirection\Shaping\ArabicShaper` is an optional, independent utility. It maps a supported subset of Arabic and Persian letters to Unicode Presentation Forms. It is not part of the BiDi algorithm and is not a general OpenType shaping implementation. Use it only on plain Arabic strings or isolated directional runs; it does not resolve BiDi level-run boundaries.

## Generated data

Run `php tools/unicode/generate-unicode-data.php /path/to/ucd` after obtaining the Unicode 18.0.0 UCD files listed in the generator header. Generated ranges are stored in `src/Bidirection/Data/UnicodeData.php`. See `UNICODE-LICENSE.md` for Unicode data attribution and terms.

## Rendering boundaries

The package does not implement Unicode line breaking, text measurement, or glyph layout. A caller that controls line boundaries must analyze the complete paragraph and call `Bidi::reorderLine()` for each resolved line. Join controls are retained, but a plain reordered string cannot carry all out-of-band joining context required when the two originally adjacent characters are separated by BiDi reordering. Prefer browser, HTML, and native text-engine BiDi and shaping support whenever available.
