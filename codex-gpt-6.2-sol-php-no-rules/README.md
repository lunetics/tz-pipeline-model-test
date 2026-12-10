# Timezone Pipeline

The program converts a local time from a source zone into a target zone and outputs the instant with UTC offset and target zone identifier. It requires PHP 8.3 or newer and uses the PHP standard library.

## Demo

```sh
php demo.php
```

The demo converts `2025-03-30 01:30:00` from `UTC` to `Europe/Berlin`. For your own timestamp, three arguments are passed.

```sh
php demo.php '2025-12-31 15:00:00' UTC Asia/Tokyo
# 2026-01-01 00:00:00 +09:00 [Asia/Tokyo]
```

The time specification has the format `YYYY-MM-DD HH:MM:SS`. Both zones use the IANA identifiers from PHP's standard list, such as `Europe/Berlin`, `America/New_York`, or `UTC`. The supported input and output years range from 0001 to 9999, as far as the PHP installation's timestamp range allows. For historical offsets the output includes offset seconds as well, where applicable.

Wall times that are skipped or occur twice in the source zone lead to an error message. The demo writes pipeline errors to STDERR and ends with status 1. On a wrong argument count it shows the invocation and ends with status 2.

## Tests

```sh
php tests.php
```

The tests cover, among other things, invalid zones, empty inputs, daylight saving transitions, midnight overflows, and the input checks of the following stages. On a failed test the test program ends with status 1.

## Step chain

`Pipeline::run()` calls four individually callable stages.

1. `ValidateInput` checks the time format, calendar values, and zone identifiers and determines the unique source instant.
2. `ConvertTimezone` checks second precision and represents the instant in the target zone.
3. `VerifyResult` compares target zone and absolute instant against the conversion request and passes the checked target time on.
4. `FormatOutput` checks the year and the precision and produces the output line.

The implementation decisions are in [DECISIONS.md](DECISIONS.md).