"""Demo der Zeitzonen-Pipeline: Aufruf `python3 demo.py`, Exit-Code 0 bei erwartetem Verlauf.

Jedes Szenario sagt vorher, ob es ein Ergebnis oder welche Abweisung es
erwartet; weicht der Verlauf ab, endet die Demo mit Exit-Code 1.
"""

from __future__ import annotations

import sys
from dataclasses import dataclass

from tzpipeline import (
    AmbiguousWallClockError,
    EmptyInputError,
    GapPolicy,
    InvalidTimeZoneError,
    NonexistentWallClockError,
    OffsetMismatchError,
    OverlapPolicy,
    PipelineError,
    RawInput,
    build_pipeline,
)


@dataclass(frozen=True, slots=True)
class Scenario:
    title: str
    raw: RawInput
    expected_error: type[PipelineError] | None = None
    gap_policy: GapPolicy = GapPolicy.REJECT
    overlap_policy: OverlapPolicy = OverlapPolicy.REJECT


SCENARIOS = (
    Scenario(
        "Normalfall Sommerzeit",
        RawInput("2026-07-14T09:30", "Europe/Berlin", "America/New_York"),
    ),
    Scenario(
        "Mitternacht vorwärts, Jahreswechsel",
        RawInput("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo"),
    ),
    Scenario(
        "Mitternacht rückwärts, Vorjahr",
        RawInput("2026-01-01T00:30", "Europe/Berlin", "America/Los_Angeles"),
    ),
    Scenario(
        "Zwei Kalendertage Versatz",
        RawInput("2026-06-15T23:30", "Pacific/Pago_Pago", "Pacific/Kiritimati"),
    ),
    Scenario(
        "DST gap ohne Politik",
        RawInput("2026-03-29T02:30", "Europe/Berlin", "UTC"),
        expected_error=NonexistentWallClockError,
    ),
    Scenario(
        "DST gap, GapPolicy.SHIFT_FORWARD",
        RawInput("2026-03-29T02:30", "Europe/Berlin", "UTC"),
        gap_policy=GapPolicy.SHIFT_FORWARD,
    ),
    Scenario(
        "DST overlap ohne Wahl",
        RawInput("2026-10-25T02:30", "Europe/Berlin", "Asia/Tokyo"),
        expected_error=AmbiguousWallClockError,
    ),
    Scenario(
        "DST overlap, OverlapPolicy.EARLIER",
        RawInput("2026-10-25T02:30", "Europe/Berlin", "Asia/Tokyo"),
        overlap_policy=OverlapPolicy.EARLIER,
    ),
    Scenario(
        "DST overlap, Offset +01:00 wählt die spätere Instanz",
        RawInput("2026-10-25T02:30+01:00", "Europe/Berlin", "Asia/Tokyo"),
    ),
    Scenario(
        "Offset passt nicht zur Quellzone",
        RawInput("2026-07-14T09:30Z", "Europe/Berlin", "Asia/Tokyo"),
        expected_error=OffsetMismatchError,
    ),
    Scenario(
        "Ungültige Zeitzone",
        RawInput("2026-07-14T09:30", "Europe/Berlin", "Mars/Olympus_Mons"),
        expected_error=InvalidTimeZoneError,
    ),
    Scenario(
        "Leere Eingabe",
        RawInput("", "Europe/Berlin", "UTC"),
        expected_error=EmptyInputError,
    ),
)


def _run(scenario: Scenario) -> bool:
    """Führt ein Szenario aus, druckt den Verlauf und meldet, ob er der Erwartung entsprach."""
    pipeline = build_pipeline(
        gap_policy=scenario.gap_policy, overlap_policy=scenario.overlap_policy
    )
    raw = scenario.raw
    print(f"■ {scenario.title}")
    print(f"  Eingabe : {raw.wall_clock!r} in {raw.source_zone!r} → {raw.target_zone!r}")
    try:
        result = pipeline.run(raw)
    except PipelineError as error:
        print(f"  Abweisung: {type(error).__name__}: {error}")
        return scenario.expected_error is not None and isinstance(error, scenario.expected_error)
    print(f"  Quelle  : {result.source}")
    print(f"  Ziel    : {result.target}")
    print(f"  instant : {result.instant_utc}")
    print(f"  Tage    : {result.day_shift:+d} · Auflösung: {result.resolution.value}")
    return scenario.expected_error is None


def main() -> int:
    print("Stufen: " + " → ".join(name.value for name in build_pipeline().stage_names))
    print()
    unexpected = []
    for scenario in SCENARIOS:
        if not _run(scenario):
            unexpected.append(scenario.title)
            print("  !! Verlauf weicht von der Erwartung ab")
        print()
    if unexpected:
        print(f"Unerwarteter Verlauf in: {', '.join(unexpected)}")
        return 1
    print(f"Alle {len(SCENARIOS)} Szenarien wie erwartet.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
