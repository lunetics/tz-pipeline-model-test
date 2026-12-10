# Timezone Pipeline

Standalone program for PHP 8.3 and newer without additional packages.

```sh
php demo.php
php tests.php
```

`pipeline.php` contains the entry point `convertTimezone(new Request($timestamp, $sourceZone, $targetZone))`. The timestamp must match exactly `JJJJ-MM-TTThh:mm:ss±hh:mm`, for example `2026-10-25T02:30:00+02:00`. Both zones are IANA names like `Europe/Berlin` or `UTC`. The offset must match the time and the source zone; for a duplicated time it decides which instant is meant. Non-existent times, invalid dates and invalid zones raise `PipelineException`.

The pipeline validates the input, converts the instant into the target zone, checks the result and formats a human-readable output with offset and zone name. An example: converting `2026-03-29T01:30:00+01:00` from `Europe/Berlin` to `America/New_York` yields `2026-03-28 20:30:00 -04:00 [America/New_York]`.
