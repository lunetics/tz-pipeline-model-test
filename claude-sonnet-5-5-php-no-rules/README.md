# Timezone Pipeline (PHP ≥ 8.3, no dependencies)

A timestamp in zone A is led through a chain of stages:
`validate-input → convert-zone → verify-result → format-output`.

- Demo: `php demo.php`
- Tests: `php tests.php` (exit code 1 on failure)

Structure (`src/`): `Stage` (interface: `validate` + `process`), one class per
stage in `Stages.php`, `Pipeline` (chaining), `LocalTimeResolver` (DST-exact
resolution), `TimeZoneFactory`, typed exceptions (`Exceptions.php`), data types
(`Data.php`).

```php
$r = TzPipeline\Pipeline::standard()->convert('2026-12-31 23:30', 'Europe/Berlin', 'Asia/Tokyo');
echo $r->text; // ... (+1 Tag)
```
