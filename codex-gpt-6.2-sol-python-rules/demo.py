"""Kommandozeileneinstieg und reproduzierbares Beispiel."""

import argparse
import sys

from timezone_pipeline import ConversionRequest, PipelineError, convert_timestamp

DEMO_REQUEST = ConversionRequest("2026-03-29T01:30", "UTC", "Europe/Berlin")


def main(arguments: list[str]) -> None:
    parser = argparse.ArgumentParser(
        description="Rechnet eine lokale Uhrzeit in eine Zielzone um."
    )
    parser.add_argument("timestamp", help="Lokale Zeit YYYY-MM-DDTHH:MM[:SS[.ffffff]]")
    parser.add_argument("source_zone", help="IANA-Quellzone")
    parser.add_argument("target_zone", help="IANA-Zielzone")
    request = DEMO_REQUEST
    if arguments:
        options = parser.parse_args(arguments)
        request = ConversionRequest(
            options.timestamp, options.source_zone, options.target_zone
        )
    try:
        output = convert_timestamp(request)
    except PipelineError as error:
        parser.exit(2, f"{parser.prog}: {error}\n")
    print(output)


if __name__ == "__main__":
    main(sys.argv[1:])
