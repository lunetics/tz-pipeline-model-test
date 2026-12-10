# Timezone Pipeline

Requires PHP 8.3 or newer, without further dependencies.

```sh
php demo.php
php tests.php
```

`convertTimezone(new TimeRequest($zeitstempel, $quellzone, $zielzone))` runs validation, conversion, result check and formatting in sequence. The timestamp uses exactly `YYYY-MM-DD HH:MM:SS`, the zones are IANA names like `Europe/Berlin` or `UTC`. The result contains local time, UTC offset and target zone. Invalid inputs and non-unique local times raise `PipelineException`. The demo reports such errors on stderr and exits with status 1.
