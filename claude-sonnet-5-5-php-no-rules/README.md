# Zeitzonen-Pipeline (PHP ≥ 8.3, ohne Abhängigkeiten)

Ein Zeitstempel in Zone A wird durch eine Kette von Stufen geführt:
`validate-input → convert-zone → verify-result → format-output`.

- Demo: `php demo.php`
- Tests: `php tests.php` (Exit-Code 1 bei Fehlschlag)

Aufbau (`src/`): `Stage` (Interface: `validate` + `process`), je Stufe eine Klasse in
`Stages.php`, `Pipeline` (Verkettung), `LocalTimeResolver` (DST-exakte Auflösung),
`TimeZoneFactory`, typisierte Exceptions (`Exceptions.php`), Datentypen (`Data.php`).

```php
$r = TzPipeline\Pipeline::standard()->convert('2026-12-31 23:30', 'Europe/Berlin', 'Asia/Tokyo');
echo $r->text; // ... (+1 Tag)
```
