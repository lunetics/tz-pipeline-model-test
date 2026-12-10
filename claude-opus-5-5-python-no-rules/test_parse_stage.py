"""Tests für Stufe 1 (parse): leere Eingabe, Zeitstempel-Format, ungültige Zeitzonen."""

import unittest
from datetime import datetime, timedelta
from unittest import mock
from zoneinfo import ZoneInfo

from tzpipeline import (
    ConversionRequest,
    EmptyInputError,
    InputError,
    InvalidTimestampError,
    InvalidTimezoneError,
)
from tzpipeline.stages import ParseStage

BERLIN = "Europe/Berlin"
TOKYO = "Asia/Tokyo"


def _request(
    timestamp: str = "2026-07-15T14:00", source: str = BERLIN, target: str = TOKYO
) -> ConversionRequest:
    return ConversionRequest(timestamp=timestamp, source_zone=source, target_zone=target)


class EmptyInputTest(unittest.TestCase):
    """Pflichtanforderung: leere Eingabe."""

    def test_empty_or_blank_fields_raise_empty_input_error_naming_the_field(self) -> None:
        stage = ParseStage()
        for blank in ("", " ", "\t\n "):
            cases = {
                "timestamp": _request(timestamp=blank),
                "source_zone": _request(source=blank),
                "target_zone": _request(target=blank),
            }
            for field_name, request in cases.items():
                with self.subTest(field=field_name, value=blank):
                    with self.assertRaises(EmptyInputError) as caught:
                        stage.run(request)
                    self.assertEqual(caught.exception.field_name, field_name)
                    self.assertEqual(caught.exception.stage, "parse")

    def test_all_fields_empty_reports_first_field(self) -> None:
        with self.assertRaises(EmptyInputError) as caught:
            ParseStage().run(ConversionRequest("", "", ""))
        self.assertEqual(caught.exception.field_name, "timestamp")

    def test_empty_input_is_an_input_error(self) -> None:
        with self.assertRaises(InputError):
            ParseStage().run(_request(timestamp=""))


class InvalidTimezoneTest(unittest.TestCase):
    """Pflichtanforderung: ungültige Zeitzone."""

    def test_invalid_zone_names_raise_invalid_timezone_error(self) -> None:
        invalid_names = {
            "Mars/Olympus_Mons": "unbekannt",
            "europe/berlin": "falsche Schreibweise",
            "Europe": "Verzeichnis statt Zone",
            "Berlin": "Stadt ohne Region",
            "../../etc/passwd": "Pfad-Traversal",
            "/etc/localtime": "absoluter Pfad",
            "UTC+2": "kein IANA-Name",
            "zone.tab": "Datei, aber keine Zonendatei",
        }
        stage = ParseStage()
        for zone_name, description in invalid_names.items():
            with self.subTest(zone=zone_name, case=description):
                with self.assertRaises(InvalidTimezoneError) as caught:
                    stage.run(_request(target=zone_name))
                self.assertEqual(caught.exception.zone_name, zone_name)
                self.assertEqual(caught.exception.field_name, "target_zone")
                self.assertEqual(caught.exception.stage, "parse")

    def test_invalid_source_zone_names_source_field(self) -> None:
        with self.assertRaises(InvalidTimezoneError) as caught:
            ParseStage().run(_request(source="Nowhere/City"))
        self.assertEqual(caught.exception.field_name, "source_zone")

    def test_unreadable_zone_file_raises_invalid_timezone_error(self) -> None:
        # Nicht portabel herstellbar (Dateirechte), daher per Mock simuliert.
        denied = PermissionError(13, "Permission denied")
        with (
            mock.patch("tzpipeline.stages.parse.ZoneInfo", side_effect=denied),
            self.assertRaises(InvalidTimezoneError) as caught,
        ):
            ParseStage().run(_request())
        self.assertIn("nicht ladbar", caught.exception.reason)
        self.assertIs(caught.exception.__cause__, denied)

    def test_message_without_stage_has_no_prefix(self) -> None:
        error = InvalidTimezoneError("target_zone", "X/Y", "unbekannt")
        self.assertIsNone(error.stage)
        self.assertEqual(str(error), error.message)

    def test_zone_name_is_case_sensitive_on_every_platform(self) -> None:
        # Auf macOS (Dateisystem ohne Groß-/Kleinschreibung) würde ZoneInfo
        # "europe/berlin" laden; der Abgleich mit der Zonenliste verhindert das.
        with self.assertRaises(InvalidTimezoneError):
            ParseStage().run(_request(source="EUROPE/BERLIN"))


class TimestampParsingTest(unittest.TestCase):
    def test_parses_iso_variants_to_naive_wall_time(self) -> None:
        expected = datetime(2026, 3, 29, 14, 30)
        for text in (
            "2026-03-29T14:30",
            "2026-03-29 14:30",
            "2026-03-29T14:30:00",
            "20260329T1430",
        ):
            with self.subTest(text=text):
                parsed = ParseStage().run(_request(timestamp=text))
                self.assertEqual(parsed.wall_time, expected)
                self.assertIsNone(parsed.wall_time.tzinfo)
                self.assertIsNone(parsed.utc_offset)

    def test_keeps_microseconds(self) -> None:
        parsed = ParseStage().run(_request(timestamp="2026-03-29T14:30:15.123456"))
        self.assertEqual(parsed.wall_time.microsecond, 123456)

    def test_explicit_offset_is_separated_from_wall_time(self) -> None:
        for text, offset in (
            ("2026-10-25T02:30+01:00", timedelta(hours=1)),
            ("2026-10-25T02:30-03:30", timedelta(hours=-3, minutes=-30)),
            ("2026-10-25T02:30Z", timedelta(0)),
        ):
            with self.subTest(text=text):
                parsed = ParseStage().run(_request(timestamp=text))
                self.assertEqual(parsed.wall_time, datetime(2026, 10, 25, 2, 30))
                self.assertIsNone(parsed.wall_time.tzinfo)
                self.assertEqual(parsed.utc_offset, offset)

    def test_surrounding_whitespace_is_ignored(self) -> None:
        parsed = ParseStage().run(
            ConversionRequest("  2026-07-15T14:00 \n", " Europe/Berlin ", TOKYO)
        )
        self.assertEqual(parsed.wall_time, datetime(2026, 7, 15, 14, 0))
        self.assertEqual(parsed.source_zone, ZoneInfo(BERLIN))

    def test_resolves_both_zones(self) -> None:
        parsed = ParseStage().run(_request())
        self.assertEqual(parsed.source_zone.key, BERLIN)
        self.assertEqual(parsed.target_zone.key, TOKYO)

    def test_rejects_malformed_timestamps(self) -> None:
        for text in (
            "29.03.2026 14:00",
            "2026-13-01T00:00",
            "2026-02-29T10:00",  # 2026 ist kein Schaltjahr
            "2026-03-29T25:00",
            "gestern",
            "2026-03-29T14:30 Europe/Berlin",
        ):
            with self.subTest(text=text):
                with self.assertRaises(InvalidTimestampError) as caught:
                    ParseStage().run(_request(timestamp=text))
                self.assertEqual(caught.exception.value, text)

    def test_rejects_date_without_time_instead_of_assuming_midnight(self) -> None:
        for text in ("2026-03-29", "20260329"):
            with self.subTest(text=text):
                with self.assertRaises(InvalidTimestampError) as caught:
                    ParseStage().run(_request(timestamp=text))
                self.assertIn("Uhrzeit fehlt", caught.exception.reason)

    def test_validate_runs_before_parsing(self) -> None:
        # Leerer Zeitstempel + ungültige Zone: Validierung schlägt zuerst an.
        with self.assertRaises(EmptyInputError):
            ParseStage().run(ConversionRequest("", "Nowhere/City", TOKYO))


if __name__ == "__main__":
    unittest.main()
