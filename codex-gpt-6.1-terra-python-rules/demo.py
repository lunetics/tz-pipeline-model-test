"""Demonstrates the conversion of a unique local instant."""

from timezone_pipeline import Request, convert


def main() -> None:
    request = Request("2024-03-31T01:30:00", "Europe/Berlin", "America/New_York")
    print(convert(request))


if __name__ == "__main__":
    main()
