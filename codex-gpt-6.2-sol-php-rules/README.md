# Timezone Pipeline

PHP CLI 8.3 or newer is required. The program uses only the PHP standard library.

## Running

```sh
php demo.php
php tests.php
```

The demo shows the year change when converting from UTC to Berlin. With three arguments you can convert your own time.

```sh
php demo.php '2024-12-31 23:30:00' UTC Europe/Berlin
```

```text
2025-01-01 00:30:00 +01:00 [Europe/Berlin]
```

The input expects `JJJJ-MM-TT HH:MM:SS` and one zone name each from
`DateTimeZone::listIdentifiers()`, such as `UTC` or `Europe/Berlin`.
Skipped and doubled times in the source zone are input errors.
The output shows the local target time, the valid UTC offset, and the
target zone. Historical offsets can additionally contain seconds.
Input errors appear on STDERR and end the demo with exit code 2.

## Step chain

1. `readInput()` checks the source zone and the time and determines the unique instant in UTC.
2. `convertToTarget()` checks the target zone name and represents the instant in the target zone.
3. `verifyResult()` compares the instant before and after the conversion and checks the target zone.
4. `formatResult()` checks second precision and formats the display.

The entry point `TimeZonePipeline::run()` delivers the output line as a string.
Invalid inputs throw `InvalidTimeInput`, violated internal invariants
throw `LogicException`. The CLI writes the line only after a successful
run.

The existing invocation `bash verify.sh` runs the syntax check, the demo, and the tests.