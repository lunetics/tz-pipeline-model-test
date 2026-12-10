"""Demo und Mini-CLI der Zeitzonen-Pipeline.

Ohne Argumente werden kommentierte Szenarien vorgeführt (Normalfall,
Datumswechsel, Sommerzeit-Lücke/-Doppelung, Fehlerfälle)::

    python3 demo.py

Mit Argumenten wird ein einzelner Zeitstempel umgerechnet::

    python3 demo.py "2026-10-25T02:30" Europe/Berlin UTC --ambiguous later

Exit-Codes: 0 = Erfolg, 1 = fachlicher Pipeline-Fehler, 2 = falsche Argumente.
"""

import argparse
import sys
from collections.abc import Sequence
from dataclasses import dataclass
from typing import TextIO

from tzpipeline import (
    AmbiguousTimePolicy,
    ConversionRequest,
    FormattedResult,
    NonexistentTimePolicy,
    PipelineError,
    build_pipeline,
)


@dataclass(frozen=True, slots=True)
class Scenario:
    """Ein vorgeführter Anwendungsfall."""

    title: str
    request: ConversionRequest
    ambiguous: AmbiguousTimePolicy = AmbiguousTimePolicy.RAISE
    nonexistent: NonexistentTimePolicy = NonexistentTimePolicy.RAISE


SCENARIOS: tuple[Scenario, ...] = (
    Scenario(
        "Normalfall: Sommerzeit Berlin → New York",
        ConversionRequest("2026-07-15T14:00", "Europe/Berlin", "America/New_York"),
    ),
    Scenario(
        "Mitternacht vorwärts: Silvester Berlin → Tokio (Jahreswechsel)",
        ConversionRequest("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo"),
    ),
    Scenario(
        "Mitternacht rückwärts: Neujahr Berlin → Los Angeles",
        ConversionRequest("2026-01-01T00:30", "Europe/Berlin", "America/Los_Angeles"),
    ),
    Scenario(
        "Datumsgrenze: Kiritimati (UTC+14) → Pago Pago (UTC−11), zwei Tage zurück",
        ConversionRequest("2026-06-01T00:30", "Pacific/Kiritimati", "Pacific/Pago_Pago"),
    ),
    Scenario(
        "Sommerzeit-Lücke, strikt (Standard): 02:30 gibt es am 29.03. in Berlin nicht",
        ConversionRequest("2026-03-29T02:30", "Europe/Berlin", "UTC"),
    ),
    Scenario(
        "Sommerzeit-Lücke mit Policy SHIFT_FORWARD",
        ConversionRequest("2026-03-29T02:30", "Europe/Berlin", "UTC"),
        nonexistent=NonexistentTimePolicy.SHIFT_FORWARD,
    ),
    Scenario(
        "Doppelte Stunde, strikt (Standard): 02:30 gibt es am 25.10. in Berlin zweimal",
        ConversionRequest("2026-10-25T02:30", "Europe/Berlin", "UTC"),
    ),
    Scenario(
        "Doppelte Stunde mit Policy LATER",
        ConversionRequest("2026-10-25T02:30", "Europe/Berlin", "UTC"),
        ambiguous=AmbiguousTimePolicy.LATER,
    ),
    Scenario(
        "Doppelte Stunde, durch Offset im Zeitstempel eindeutig",
        ConversionRequest("2026-10-25T02:30+02:00", "Europe/Berlin", "UTC"),
    ),
    Scenario(
        "Ziel in doppelter Stunde: UTC → Sydney (05.04., zweites 02:30 = AEST)",
        ConversionRequest("2026-04-04T16:30", "UTC", "Australia/Sydney"),
    ),
    Scenario(
        "Fehler: unbekannte Zeitzone",
        ConversionRequest("2026-07-15T14:00", "Europe/Berlin", "Mars/Olympus_Mons"),
    ),
    Scenario(
        "Fehler: leere Eingabe",
        ConversionRequest("   ", "Europe/Berlin", "Asia/Tokyo"),
    ),
    Scenario(
        "Fehler: kein ISO-8601-Format",
        ConversionRequest("29.03.2026 14:00", "Europe/Berlin", "Asia/Tokyo"),
    ),
    Scenario(
        "Fehler: Offset passt nicht zur Quellzone",
        ConversionRequest("2026-07-15T14:00+01:00", "Europe/Berlin", "Asia/Tokyo"),
    ),
    Scenario(
        "Fehler: Ergebnis jenseits von Jahr 9999",
        ConversionRequest("9999-12-31T23:00", "UTC", "Pacific/Kiritimati"),
    ),
)


def run_scenarios(out: TextIO) -> int:
    """Führt alle Szenarien vor. Fachliche Fehler sind hier gewollt → Exit 0."""
    for number, scenario in enumerate(SCENARIOS, start=1):
        out.write(f"\n{number:>2}. {scenario.title}\n")
        _write_request(out, scenario.request)
        policies = _describe_policies(scenario.ambiguous, scenario.nonexistent)
        if policies:
            out.write(f"    Policy  : {policies}\n")
        pipeline = build_pipeline(ambiguous=scenario.ambiguous, nonexistent=scenario.nonexistent)
        try:
            _write_result(out, pipeline.run(scenario.request))
        except PipelineError as error:
            _write_error(out, error)
    out.write("\n")
    return 0


def convert_single(arguments: argparse.Namespace, out: TextIO, err: TextIO) -> int:
    """Rechnet einen per Kommandozeile übergebenen Zeitstempel um."""
    request = ConversionRequest(arguments.timestamp, arguments.source_zone, arguments.target_zone)
    pipeline = build_pipeline(
        ambiguous=AmbiguousTimePolicy(arguments.ambiguous),
        nonexistent=NonexistentTimePolicy(arguments.nonexistent),
    )
    try:
        result = pipeline.run(request)
    except PipelineError as error:
        _write_error(err, error)
        return 1
    _write_request(out, request)
    _write_result(out, result)
    return 0


def _write_request(out: TextIO, request: ConversionRequest) -> None:
    out.write(
        f"    Eingabe : {request.timestamp!r} [{request.source_zone}] → [{request.target_zone}]\n"
    )


def _write_result(out: TextIO, result: FormattedResult) -> None:
    out.write(f"    Ausgabe : {result.display}\n")
    out.write(f"    ISO     : {result.iso}\n")


def _write_error(out: TextIO, error: PipelineError) -> None:
    out.write(f"    FEHLER  : {type(error).__name__} in Stufe '{error.stage}'\n")
    out.write(f"              {error.message}\n")


def _describe_policies(ambiguous: AmbiguousTimePolicy, nonexistent: NonexistentTimePolicy) -> str:
    parts = []
    if ambiguous is not AmbiguousTimePolicy.RAISE:
        parts.append(f"ambiguous={ambiguous.value}")
    if nonexistent is not NonexistentTimePolicy.RAISE:
        parts.append(f"nonexistent={nonexistent.value}")
    return ", ".join(parts)


def _build_argument_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        description="Rechnet einen Zeitstempel über die Zeitzonen-Pipeline von Zone A nach Zone B "
        "um. Ohne Argumente: Szenario-Demo.",
    )
    parser.add_argument("timestamp", help="ISO 8601, z. B. 2026-03-29T14:30 oder …+02:00")
    parser.add_argument("source_zone", help="IANA-Quellzone, z. B. Europe/Berlin")
    parser.add_argument("target_zone", help="IANA-Zielzone, z. B. Asia/Tokyo")
    parser.add_argument(
        "--ambiguous",
        choices=[policy.value for policy in AmbiguousTimePolicy],
        default=AmbiguousTimePolicy.RAISE.value,
        help="Umgang mit doppelt vorkommenden Ortszeiten (Standard: raise)",
    )
    parser.add_argument(
        "--nonexistent",
        choices=[policy.value for policy in NonexistentTimePolicy],
        default=NonexistentTimePolicy.RAISE.value,
        help="Umgang mit übersprungenen Ortszeiten (Standard: raise)",
    )
    return parser


def main(
    argv: Sequence[str] | None = None,
    out: TextIO | None = None,
    err: TextIO | None = None,
) -> int:
    """Einstiegspunkt; ``argv`` ohne Programmnamen (None = sys.argv[1:])."""
    arguments = list(sys.argv[1:] if argv is None else argv)
    stdout = sys.stdout if out is None else out
    stderr = sys.stderr if err is None else err
    if not arguments:
        return run_scenarios(stdout)
    return convert_single(_build_argument_parser().parse_args(arguments), stdout, stderr)


if __name__ == "__main__":
    sys.exit(main())
