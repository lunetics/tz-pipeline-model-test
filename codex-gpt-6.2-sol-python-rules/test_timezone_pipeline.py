"""Vertragstests für die Pipeline und ihren Kommandozeileneinstieg."""

import subprocess
import sys
import unittest
from datetime import UTC, datetime
from zoneinfo import ZoneInfo

from timezone_pipeline import (
    AmbiguousLocalTimeError,
    ConversionError,
    ConversionInput,
    ConversionRequest,
    ConversionResult,
    ConvertTime,
    FormatOutput,
    InvalidInputError,
    InvalidTimeZoneError,
    NonexistentLocalTimeError,
    OutputValidationError,
    ResultValidationError,
    VerifyResult,
    convert_timestamp,
)


class PipelineTest(unittest.TestCase):
    def test_rejects_empty_fields(self) -> None:
        """new-behavior: jedes leere Pflichtfeld wird benannt."""
        for field in ("timestamp", "source_zone", "target_zone"):
            values = {
                "timestamp": "2026-03-29T01:30",
                "source_zone": "UTC",
                "target_zone": "Europe/Berlin",
            }
            values[field] = "  "
            with self.subTest(field=field):
                with self.assertRaises(InvalidInputError) as raised:
                    convert_timestamp(ConversionRequest(**values))
                self.assertEqual(raised.exception.field, field)

    def test_rejects_unavailable_or_malformed_zone(self) -> None:
        """new-behavior: Quell- und Zielzonen werden geladen und geprüft."""
        cases = (
            ("source_zone", "Invalid/Zone", "UTC"),
            ("target_zone", "UTC", "Invalid/Zone"),
            ("target_zone", "UTC", "../Europe/Berlin"),
        )
        for field, source, target in cases:
            with self.subTest(source=source, target=target):
                with self.assertRaises(InvalidTimeZoneError) as raised:
                    convert_timestamp(
                        ConversionRequest("2026-03-29T01:30", source, target)
                    )
                self.assertEqual(raised.exception.field, field)

    def test_rejects_invalid_timestamp_formats(self) -> None:
        """new-behavior: die Grenze verlangt eine lokale Uhrzeit im Sollformat."""
        for timestamp in ("2026-02-30T12:00", "2026-03-29", "2026-03-29T01:30+01:00"):
            with self.subTest(timestamp=timestamp):
                with self.assertRaises(InvalidInputError) as raised:
                    convert_timestamp(
                        ConversionRequest(timestamp, "Europe/Berlin", "UTC")
                    )
                self.assertEqual(raised.exception.field, "timestamp")

    def test_crosses_spring_transition_in_target_zone(self) -> None:
        """new-behavior: Berliner Uhren springen von 01:59 auf 03:00."""
        cases = (
            ("2026-03-29T00:59", "2026-03-29T01:59:00+01:00 [Europe/Berlin]"),
            ("2026-03-29T01:00", "2026-03-29T03:00:00+02:00 [Europe/Berlin]"),
        )
        for timestamp, expected in cases:
            with self.subTest(timestamp=timestamp):
                self.assertEqual(
                    convert_timestamp(
                        ConversionRequest(timestamp, "UTC", "Europe/Berlin")
                    ),
                    expected,
                )

    def test_distinguishes_both_occurrences_in_target_zone(self) -> None:
        """new-behavior: der Offset unterscheidet die doppelte Zieluhrzeit."""
        cases = (
            ("2026-10-25T00:30", "2026-10-25T02:30:00+02:00 [Europe/Berlin]"),
            ("2026-10-25T01:30", "2026-10-25T02:30:00+01:00 [Europe/Berlin]"),
        )
        for timestamp, expected in cases:
            with self.subTest(timestamp=timestamp):
                self.assertEqual(
                    convert_timestamp(
                        ConversionRequest(timestamp, "UTC", "Europe/Berlin")
                    ),
                    expected,
                )

    def test_rejects_gap_in_source_zone(self) -> None:
        """new-behavior: eine übersprungene Quellzeit wird abgewiesen."""
        with self.assertRaises(NonexistentLocalTimeError):
            convert_timestamp(
                ConversionRequest("2026-03-29T02:30", "Europe/Berlin", "UTC")
            )

    def test_rejects_overlap_in_source_zone(self) -> None:
        """new-behavior: bei doppelter Quellzeit gilt keine implizite Fold-Wahl."""
        with self.assertRaises(AmbiguousLocalTimeError):
            convert_timestamp(
                ConversionRequest("2026-10-25T02:30", "Europe/Berlin", "UTC")
            )

    def test_crosses_midnight_and_preserves_microseconds(self) -> None:
        """new-behavior: Mikrosekunden bleiben über den Jahreswechsel erhalten."""
        request = ConversionRequest(
            "2026-12-31T23:45:12.123456", "Europe/London", "Asia/Kolkata"
        )
        self.assertEqual(
            convert_timestamp(request),
            "2027-01-01T05:15:12.123456+05:30 [Asia/Kolkata]",
        )

    def test_converter_requires_utc_instant(self) -> None:
        """new-behavior: der Konverter verlangt UTC-Zeitpunkte."""
        berlin = ZoneInfo("Europe/Berlin")
        source = ConversionInput(datetime(2026, 6, 1, tzinfo=berlin), berlin)
        with self.assertRaises(ConversionError) as raised:
            ConvertTime.run(source)
        self.assertEqual(raised.exception.field, "instant")

    def test_conversion_range_error_is_typed(self) -> None:
        """new-behavior: ein Jahr außerhalb von datetime wird sichtbar gemeldet."""
        request = ConversionRequest("9999-12-31T23:59", "UTC", "Asia/Kolkata")
        with self.assertRaises(ConversionError) as raised:
            convert_timestamp(request)
        self.assertIsInstance(raised.exception.__cause__, OverflowError)

    def test_verifier_rejects_wrong_zone_with_same_offset(self) -> None:
        """new-behavior: derselbe Offset kann zu einer anderen Zone gehören."""
        instant = datetime(2026, 1, 1, tzinfo=UTC)
        result = ConversionResult(
            instant, ZoneInfo("UTC"), instant.astimezone(ZoneInfo("Etc/GMT"))
        )
        with self.assertRaisesRegex(ResultValidationError, "erwartete Zielzone"):
            VerifyResult.run(result)

    def test_verifier_rejects_wrong_occurrence_in_overlap(self) -> None:
        """new-behavior: der andere Fold bezeichnet einen anderen Zeitpunkt."""
        berlin = ZoneInfo("Europe/Berlin")
        instant = datetime(2026, 10, 25, 0, 30, tzinfo=UTC)
        wrong_occurrence = datetime(2026, 10, 25, 2, 30, tzinfo=berlin, fold=1)
        with self.assertRaisesRegex(ResultValidationError, "Zeitpunkt verändert"):
            VerifyResult.run(ConversionResult(instant, berlin, wrong_occurrence))

    def test_verifier_rejects_nonexistent_target_label(self) -> None:
        """new-behavior: selbst der passende UTC-Wert legitimiert keine DST-Lücke."""
        berlin = ZoneInfo("Europe/Berlin")
        instant = datetime(2026, 3, 29, 1, 30, tzinfo=UTC)
        nonexistent = datetime(2026, 3, 29, 2, 30, tzinfo=berlin)
        with self.assertRaisesRegex(ResultValidationError, "IANA-Zone ungültig"):
            VerifyResult.run(ConversionResult(instant, berlin, nonexistent))

    def test_formatter_requires_named_zone(self) -> None:
        """new-behavior: die Ausgabe verlangt eine benannte IANA-Zielzone."""
        with self.assertRaises(OutputValidationError) as raised:
            FormatOutput.run(datetime(2026, 1, 1, tzinfo=UTC))
        self.assertEqual(raised.exception.field, "local_time")


class CommandLineTest(unittest.TestCase):
    def test_demo_outputs_expected_time(self) -> None:
        """new-behavior: ohne Argumente läuft das dokumentierte Beispiel."""
        result = subprocess.run(
            [sys.executable, "demo.py"], capture_output=True, text=True, check=True
        )
        self.assertEqual(result.stdout, "2026-03-29T03:30:00+02:00 [Europe/Berlin]\n")
        self.assertEqual(result.stderr, "")

    def test_explicit_arguments_run_the_same_pipeline(self) -> None:
        """new-behavior: ein expliziter Aufruf rechnet die Quellzone um."""
        result = subprocess.run(
            [sys.executable, "demo.py", "2026-01-01T00:15", "Asia/Tokyo", "UTC"],
            capture_output=True,
            text=True,
            check=True,
        )
        self.assertEqual(result.stdout, "2025-12-31T15:15:00+00:00 [UTC]\n")

    def test_explicit_empty_argument_fails(self) -> None:
        """new-behavior: eine explizit leere Eingabe meldet Fehler und Status 2."""
        result = subprocess.run(
            [sys.executable, "demo.py", "", "UTC", "Europe/Berlin"],
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(result.returncode, 2)
        self.assertEqual(result.stdout, "")
        self.assertIn("timestamp benötigt eine Texteingabe", result.stderr)

    def test_missing_argument_does_not_run_demo(self) -> None:
        """new-behavior: ein unvollständiger Aufruf meldet das fehlende Argument."""
        result = subprocess.run(
            [sys.executable, "demo.py", "2026-01-01T00:00", "UTC"],
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(result.returncode, 2)
        self.assertEqual(result.stdout, "")
        self.assertIn("required: target_zone", result.stderr)
