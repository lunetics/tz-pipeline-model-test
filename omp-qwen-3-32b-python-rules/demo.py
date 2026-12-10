"""Demo for the timezone pipeline.

Shows the happy path (a timestamp received in zone A, output in zone B)
and the visible errors: empty input, unknown zone,
date overflow as well as the DST cases overlap and gap.
"""

from timezone_pipeline import (
    PipelineError,
    TimestampPipeline,
    TimestampRequest,
)


def show(label: str, request: TimestampRequest) -> None:
    """Runs one input through the pipeline and prints the result."""
    result = TimestampPipeline().run(request)
    print(label)
    print(
        f"  Eingang : {request.raw_timestamp!r}"
        f"  Zone A={request.source_zone}  Zone B={request.target_zone}"
    )
    print(f"  canonical (maschinell): {result.canonical_utc}")
    print(f"  Anzeige (für Menschen): {result.human_readable}")
    print()


def show_error(label: str, request: TimestampRequest) -> None:
    """Shows a rejected input with its error type and attributes."""
    try:
        TimestampPipeline().run(request)
    except PipelineError as err:
        print(label)
        print(
            f"  Eingang : {request.raw_timestamp!r}"
            f"  Zone A={request.source_zone}  Zone B={request.target_zone}"
        )
        print(f"  Fehler  : {type(err).__name__}: {err}")
        print()


def main() -> None:
    print("=== Zeitzonen-Pipeline: Demo ===")
    print()

    show(
        "Naiver Eingang wird in Zone A gedeutet (ausdrückliche Fachpolitik):",
        TimestampRequest("2026-06-15 12:00:00", "Europe/Berlin", "UTC"),
    )
    show(
        "Offset-Eingang behält seinen Offset; Zielzone trägt die Ausgabe:",
        TimestampRequest("2026-10-26T00:30:00+09:00", "Asia/Tokyo", "Europe/Berlin"),
    )
    show(
        "DST-Überlap, expliziter Offset entscheidet — frühere Instanz:",
        TimestampRequest("2026-10-25T02:30:00+02:00", "Europe/Berlin", "UTC"),
    )
    show(
        "DST-Überlap, spätere Instanz:",
        TimestampRequest("2026-10-25T02:30:00+01:00", "Europe/Berlin", "UTC"),
    )
    show(
        "DST-Lücke (02:30 existiert nicht) — vorwärts verschoben:",
        TimestampRequest("2026-03-29 02:30:00", "Europe/Berlin", "UTC"),
    )

    show_error(
        "Leere Eingabe wird abgewiesen:",
        TimestampRequest("", "Europe/Berlin", "UTC"),
    )
    show_error(
        "Unbekannte Zone wird abgewiesen:",
        TimestampRequest("2026-06-15T12:00:00Z", "Mars/Olympus", "UTC"),
    )
    show_error(
        "Datumsüberlauf (30. Februar) wird abgewiesen:",
        TimestampRequest("2026-02-30T12:00:00Z", "UTC", "UTC"),
    )


if __name__ == "__main__":
    main()
