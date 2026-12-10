"""Run example conversions with the timezone pipeline."""

from timezone_pipeline import NonexistentTimeError, convert_timestamp


def main() -> None:
    examples = (
        ("2024-01-01T23:45:00", "America/New_York", "Europe/Berlin"),
        ("2024-03-31T01:00:00", "UTC", "Europe/Berlin"),
    )
    for timestamp, source, target in examples:
        result = convert_timestamp(timestamp, source, target)
        print(f"{timestamp} [{source}] → {target} → {result}")

    try:
        convert_timestamp("2024-03-31T02:30:00", "Europe/Berlin", "UTC")
    except NonexistentTimeError as error:
        print(f"{type(error).__name__}: {error}")


if __name__ == "__main__":
    main()
