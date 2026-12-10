"""Stufe 1 — Parse: Pflichtfelder, Grammatik der wall-clock time, Zonennamen."""

from __future__ import annotations

import unittest
from datetime import date, time, timedelta
from zoneinfo import ZoneInfo

from tzpipeline import (
    EmptyInputError,
    InputField,
    InvalidTimeZoneError,
    InvalidWallClockError,
    RawInput,
    StageName,
)
from tzpipeline.stages import ParseStage


def _raw(
    wall_clock: str = "2026-07-14T09:30",
    source_zone: str = "Europe/Berlin",
    target_zone: str = "America/New_York",
) -> RawInput:
    return RawInput(wall_clock=wall_clock, source_zone=source_zone, target_zone=target_zone)


class EmptyInputTest(unittest.TestCase):
    def test_each_empty_field_is_named_in_the_error(self) -> None:
        cases = (
            (InputField.WALL_CLOCK, _raw(wall_clock="")),
            (InputField.SOURCE_ZONE, _raw(source_zone="")),
            (InputField.TARGET_ZONE, _raw(target_zone="")),
        )
        for field, raw in cases:
            with self.subTest(field=field), self.assertRaises(EmptyInputError) as caught:
                ParseStage().run(raw)
            self.assertIs(caught.exception.field, field)
            self.assertIs(caught.exception.stage, StageName.PARSE)

    def test_whitespace_only_counts_as_empty(self) -> None:
        with self.assertRaises(EmptyInputError) as caught:
            ParseStage().run(_raw(source_zone=" \t\n"))
        self.assertIs(caught.exception.field, InputField.SOURCE_ZONE)

    def test_all_fields_empty_reports_the_first(self) -> None:
        with self.assertRaises(EmptyInputError) as caught:
            ParseStage().run(RawInput(wall_clock="", source_zone="", target_zone=""))
        self.assertIs(caught.exception.field, InputField.WALL_CLOCK)


class WallClockGrammarTest(unittest.TestCase):
    def test_without_offset_yields_wall_clock_and_no_offset(self) -> None:
        parsed = ParseStage().run(_raw(wall_clock="2026-07-14T09:30"))
        self.assertEqual(parsed.wall_clock.calendar_date, date(2026, 7, 14))
        self.assertEqual(parsed.wall_clock.time_of_day, time(9, 30))
        self.assertIsNone(parsed.wall_clock.time_of_day.tzinfo)
        self.assertIsNone(parsed.stated_offset)

    def test_seconds_and_fraction_are_kept(self) -> None:
        parsed = ParseStage().run(_raw(wall_clock="2026-07-14T09:30:15.25"))
        self.assertEqual(parsed.wall_clock.time_of_day, time(9, 30, 15, 250_000))

    def test_offset_channel_is_parsed_into_timedelta(self) -> None:
        cases = (
            ("2026-07-14T09:30Z", timedelta(0)),
            ("2026-07-14T09:30+02:00", timedelta(hours=2)),
            ("2026-07-14T09:30:00+05:45", timedelta(hours=5, minutes=45)),
            ("2026-07-14T09:30-03:30", -timedelta(hours=3, minutes=30)),
        )
        for text, expected in cases:
            with self.subTest(text=text):
                parsed = ParseStage().run(_raw(wall_clock=text))
                self.assertEqual(parsed.stated_offset, expected)
                self.assertEqual(parsed.wall_clock.time_of_day.replace(second=0), time(9, 30))

    def test_rejects_text_outside_the_declared_notation(self) -> None:
        cases = (
            "2026-10-25",  # calendar date ohne time of day wird nicht zu Mitternacht
            "2026-10-25 10:00",  # Leerzeichen statt T: nicht deklariert
            "20261025T1000",  # Basisformat: nicht deklariert
            "2026-10-25T10",  # Minuten fehlen
            " 2026-10-25T10:00",  # Leerraum wird nicht still entfernt
            "2026-10-25T10:00+0100",  # Offset ohne Doppelpunkt
            "2026-10-25T10:00[Europe/Berlin]",  # Zone gehört in source_zone
            "２０２６-10-25T10:00",  # Unicode-Ziffern
            "gestern",
        )
        for text in cases:
            with self.subTest(text=text), self.assertRaises(InvalidWallClockError) as caught:
                ParseStage().run(_raw(wall_clock=text))
            self.assertEqual(caught.exception.value, text)
            self.assertIn("JJJJ-MM-TTThh:mm", caught.exception.reason)

    def test_rejects_values_outside_the_calendar(self) -> None:
        cases = (
            ("2026-02-29T10:00", "day"),  # 2026 ist kein Schaltjahr
            ("2026-13-01T10:00", "month"),
            ("2026-10-25T24:00", "hour"),  # 3.14-fromisoformat rollte hier auf den Folgetag
            ("2026-10-25T10:60", "minute"),
            ("2026-12-31T23:59:60", "second"),  # Schaltsekunde: datetime kennt sie nicht
            ("0000-01-01T00:00", "year"),
        )
        for text, unit in cases:
            with self.subTest(text=text), self.assertRaises(InvalidWallClockError) as caught:
                ParseStage().run(_raw(wall_clock=text))
            self.assertIn(unit, caught.exception.reason)

    def test_rejects_offsets_outside_the_offset_range(self) -> None:
        for text in ("2026-07-14T09:30+24:00", "2026-07-14T09:30+01:60"):
            with self.subTest(text=text), self.assertRaises(InvalidWallClockError) as caught:
                ParseStage().run(_raw(wall_clock=text))
            self.assertIn("±23:59", caught.exception.reason)

    def test_rejects_unknown_local_offset(self) -> None:
        with self.assertRaises(InvalidWallClockError) as caught:
            ParseStage().run(_raw(wall_clock="2026-07-14T09:30-00:00"))
        self.assertIn("unbekannt", caught.exception.reason)


class ZoneNameTest(unittest.TestCase):
    def test_loads_iana_zones(self) -> None:
        parsed = ParseStage().run(_raw(source_zone="Asia/Kathmandu", target_zone="UTC"))
        self.assertEqual(parsed.source_zone, ZoneInfo("Asia/Kathmandu"))
        self.assertEqual(parsed.target_zone, ZoneInfo("UTC"))

    def test_rejects_invalid_zone_in_either_field(self) -> None:
        names = (
            "Mars/Olympus_Mons",  # unbekannt
            "europe/berlin",  # Groß-/Kleinschreibung zählt
            "Europe/Berlin ",  # Leerraum wird nicht still entfernt
            "Europe",  # Verzeichnis, keine Zone
            "../../etc/passwd",  # Pfad
            "/etc/localtime",  # absoluter Pfad
            "posixrules",  # ladbar, aber kein IANA-Name
            "+01:00",  # ein Offset ist keine Zone
        )
        for field in (InputField.SOURCE_ZONE, InputField.TARGET_ZONE):
            for name in names:
                raw = (
                    _raw(source_zone=name)
                    if field is InputField.SOURCE_ZONE
                    else _raw(target_zone=name)
                )
                with self.subTest(field=field, name=name):
                    with self.assertRaises(InvalidTimeZoneError) as caught:
                        ParseStage().run(raw)
                    self.assertIs(caught.exception.field, field)
                    self.assertEqual(caught.exception.value, name)
                    self.assertIn("unbekannter Name", caught.exception.reason)

    def test_rejects_loadable_names_that_name_no_place(self) -> None:
        cases = (("localtime", "Systemzone"), ("Factory", "Platzhalter"))
        for name, reason in cases:
            with self.subTest(name=name), self.assertRaises(InvalidTimeZoneError) as caught:
                ParseStage().run(_raw(target_zone=name))
            self.assertIn(reason, caught.exception.reason)


if __name__ == "__main__":
    unittest.main()
