#!/usr/bin/env python3
"""Demo für die Zeitzonen-Pipeline.

Aufruf: ``python3 demo.py``

Zeigt erfolgreiche Läufe (DST-Übergang, Mitternacht-Überlauf in beide
Richtungen) und damit, dass Fehler sichtbar werden: jede Stufe wirft eine
typisierte Exception aus der ``PipelineError``-Familie statt still zu
schlucken.
"""

from __future__ import annotations

from tz_pipeline import PipelineError, TimestampPipeline


def show(title: str, pipeline: TimestampPipeline, raw: str) -> None:
    print(f"\n=== {title} ===")
    print(f"Eingang: {raw!r}  ->  Ketten-Stufen: {' -> '.join(pipeline.stage_names)}")
    try:
        print(pipeline.run(raw))
    except PipelineError as exc:
        print(f"FEHLER {type(exc).__name__}: {exc}")


def main() -> None:
    berlin_to_new_york = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
    berlin_to_tokyo = TimestampPipeline.standard("Europe/Berlin", "Asia/Tokyo")

    show(
        "Sommerzeit-Übergang EU (DST-Anfang 29.03.2026, 02:00 Uhr)",
        berlin_to_new_york,
        "2026-03-29T01:30:00",
    )
    show(
        "Nicht existierende Zeit (Lücke 02:00-03:00, fold=0 => alter Offset)",
        berlin_to_new_york,
        "2026-03-29T02:30:00",
    )
    show(
        "Mitternacht-Überlauf rückwärts (Berlin -> New York, Tag zurück)",
        berlin_to_new_york,
        "2026-01-10T00:30:00",
    )
    show(
        "Mitternacht-Überlauf vorwärts (Berlin -> Tokyo, Tag vor)",
        berlin_to_tokyo,
        "2026-06-15T23:30:00",
    )

    print("\n=== Fehler werden sichtbar ===")
    failures: list[tuple[str, object]] = [
        ("leere Eingabe", lambda: berlin_to_new_york.run("")),
        ("Whitespace-Eingabe", lambda: berlin_to_new_york.run("   ")),
        ("defekter Zeitstempel", lambda: berlin_to_new_york.run("morgen früh")),
        ("unbekannte Zielzone", lambda: TimestampPipeline.standard("Europe/Berlin", "Gotham")),
    ]
    for label, action in failures:
        try:
            action()  # type: ignore[operator]
        except PipelineError as exc:
            print(f"{label}: {type(exc).__name__}: {exc}")


if __name__ == "__main__":
    main()
