# Zeitzonen-Pipeline als Schritt-Kette (PHP ≥ 8.3)

Ein Zeitstempel in Zone A wird durch eine Kette von Stufen geführt und in Zone B ausgegeben:
**lesen/validieren → umformen → Ergebnis prüfen → ausgeben**. Nur PHP-Standardbibliothek, kein Composer.

## Einstiegspunkte

| Zweck | Aufruf |
|---|---|
| Demo | `php demo.php` |
| Tests | `php tests.php` (Exit 0 = alles grün) |
| Lint + Demo + Tests | `bash verify.sh` |

## Aufbau (`src/`, Namespace `App\Timezone\`)

| Ordner | Inhalt |
|---|---|
| `Stage/` | `ParseRequestStage` → `ConvertZoneStage` → `VerifyConversionStage` → `RenderStage`; je Stufe ein aufrufbares Objekt mit eigener Ein-/Ausgabe-Klasse |
| `Validation/` | je Stufe ein Validator für ihre Eingabe |
| `Parsing/` | `TimestampReader` (Format, Offset-Politik), `WallClockResolver` (DST gap/overlap) |
| `Value/` | unveränderliche Werte: `RawRequest`, `ZoneId`, `ParsedRequest`, `ConvertedInstant`, `VerifiedConversion`, `RenderedOutput` |
| `Exception/` | typisierte Fehler, alle von `PipelineException` |
| `Pipeline/` | generische, unveränderliche `Pipeline`; `TimezonePipeline::create()` baut die Standardkette |

```php
require 'bootstrap.php';
$out = App\Timezone\Pipeline\TimezonePipeline::create()
    ->process(new App\Timezone\Value\RawRequest('2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo'));
echo $out->toText();
// 2027-01-01T07:30:00+09:00 [Asia/Tokyo] (UTC 2026-12-31T22:30:00Z, Tagesverschiebung +1)
```

Eingabeformate: `Y-m-d H:i:s`, `Y-m-d\TH:i:s` (in der Quellzone gedeutet) oder `Y-m-d\TH:i:s` mit Offset/`Z`
(muss zur Quellzone passen). Entscheidungen und Begründungen: [DECISIONS.md](DECISIONS.md).
