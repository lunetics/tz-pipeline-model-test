"""Tests für die Zeitzonen-Pipeline (``tz_pipeline``).

Deckt mindestens ab, was die Aufgabe verlangt: ungültige Zeitzone,
DST-/Sommerzeit-Übergang, Datumsüberlauf (Mitternacht), leere Eingabe —
plus Stufen-Isolation, Fehler-Typisierung und Ende-zu-Ende-Läufe.

Aufruf: ``python3 -m unittest discover``
"""

from __future__ import annotations

import unittest
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

from tz_pipeline import (
    CheckedConversion,
    Conversion,
    ConvertStep,
    CheckStep,
    EmptyInputError,
    FormatStep,
    InvariantError,
    MalformedTimestampError,
    NaiveTimestampError,
    OffsetDirection,
    ParseStep,
    PipelineError,
    TimestampPipeline,
    TransitionReport,
    UnknownZoneError,
    ZoneResolver,
)

BERLIN = ZoneInfo("Europe/Berlin")
NEW_YORK = ZoneInfo("America/New_York")
TOKYO = ZoneInfo("Asia/Tokyo")


class TestZoneResolver(unittest.TestCase):
    """Ungültige Zeitzone."""

    def test_valid_key_resolves(self) -> None:
        self.assertIsInstance(ZoneResolver.resolve("Europe/Berlin"), ZoneInfo)

    def test_unknown_key_raises_typed_error(self) -> None:
        with self.assertRaises(UnknownZoneError) as ctx:
            ZoneResolver.resolve("Mars/Olympus")
        self.assertEqual(ctx.exception.key, "Mars/Olympus")

    def test_empty_key_raises_typed_error(self) -> None:
        with self.assertRaises(UnknownZoneError):
            ZoneResolver.resolve("")

    def test_pipeline_fails_fast_on_unknown_target_zone(self) -> None:
        with self.assertRaises(UnknownZoneError):
            TimestampPipeline.standard("Europe/Berlin", "Gotham")


class TestParseStep(unittest.TestCase):
    """Stufe 1: leere Eingabe, defakte Formate, Zonen-Anhaftung."""

    def setUp(self) -> None:
        self.step = ParseStep(BERLIN)

    def test_none_is_empty_input(self) -> None:
        with self.assertRaises(EmptyInputError):
            self.step.apply(None)

    def test_empty_string_is_empty_input(self) -> None:
        with self.assertRaises(EmptyInputError):
            self.step.apply("")

    def test_whitespace_only_is_empty_input(self) -> None:
        with self.assertRaises(EmptyInputError):
            self.step.apply("   \t ")

    def test_non_string_is_malformed(self) -> None:
        with self.assertRaises(MalformedTimestampError):
            self.step.apply(20260329)

    def test_unparseable_string_is_malformed(self) -> None:
        with self.assertRaises(MalformedTimestampError):
            self.step.apply("morgen früh")

    def test_naive_input_gets_source_zone(self) -> None:
        parsed = self.step.apply("2026-06-15T23:30:00")
        self.assertIsNotNone(parsed.tzinfo)
        self.assertEqual(parsed.utcoffset(), timedelta(hours=2))  # CEST
        self.assertEqual(parsed.tzname(), "CEST")

    def test_surrounding_whitespace_is_tolerated(self) -> None:
        parsed = self.step.apply("  2026-06-15T23:30:00  ")
        self.assertEqual(parsed.isoformat(), "2026-06-15T23:30:00+02:00")

    def test_explicit_offset_keeps_instant_and_normalizes_to_source(self) -> None:
        # 01:30+05:00 == 20:30 UTC == 21:30 CET in Berlin (DST folgt erst am 29.03.)
        parsed = self.step.apply("2026-03-29T01:30:00+05:00")
        self.assertEqual(parsed.isoformat(), "2026-03-28T21:30:00+01:00")

    def test_error_is_pipeline_error(self) -> None:
        with self.assertRaises(PipelineError):
            self.step.apply("")


class TestConvertStep(unittest.TestCase):
    """Stufe 2: Umformung in die Zielzone, Validierung der Eingabe."""

    def setUp(self) -> None:
        self.step = ConvertStep(NEW_YORK)

    def test_converts_same_instant_to_target_zone(self) -> None:
        original = datetime(2026, 6, 15, 23, 30, tzinfo=BERLIN)
        conversion = self.step.apply(original)
        self.assertIsInstance(conversion, Conversion)
        self.assertEqual(conversion.original, original)
        self.assertEqual(conversion.converted.isoformat(), "2026-06-15T17:30:00-04:00")
        self.assertEqual(conversion.original, conversion.converted)  # gleicher Instant

    def test_naive_input_raises(self) -> None:
        with self.assertRaises(NaiveTimestampError):
            self.step.apply(datetime(2026, 6, 15, 23, 30))

    def test_wrong_type_raises_invariant_error(self) -> None:
        with self.assertRaises(InvariantError):
            self.step.apply("2026-06-15T23:30:00")


class TestCheckStep(unittest.TestCase):
    """Stufe 3: Instant-Invariante, Naiv-Prüfung, Bericht."""

    def test_happy_path_produces_report(self) -> None:
        original = datetime(2026, 3, 29, 1, 30, tzinfo=BERLIN)  # CET, vor dem Sprung
        conversion = Conversion(original=original, converted=original.astimezone(NEW_YORK))
        checked = CheckStep().apply(conversion)
        self.assertIsInstance(checked, CheckedConversion)
        report = checked.report
        self.assertEqual(report.source_offset, timedelta(hours=1))
        self.assertEqual(report.target_offset, timedelta(hours=-4))
        self.assertEqual(report.offset_delta, timedelta(hours=-5))
        self.assertIs(report.direction, OffsetDirection.BACKWARD)
        self.assertFalse(report.source_dst)  # Berlin noch Standardzeit
        self.assertTrue(report.target_dst)  # New York schon EDT
        self.assertTrue(report.date_changed)
        self.assertEqual(report.date_shift_days, -1)

    def test_changed_instant_violates_invariant(self) -> None:
        broken = Conversion(
            original=datetime(2026, 1, 1, 0, 0, tzinfo=timezone.utc),
            converted=datetime(2026, 1, 1, 1, 0, tzinfo=timezone.utc),
        )
        with self.assertRaises(InvariantError):
            CheckStep().apply(broken)

    def test_naive_side_raises(self) -> None:
        broken = Conversion(
            original=datetime(2026, 1, 1, 0, 0),  # naive
            converted=datetime(2026, 1, 1, 0, 0, tzinfo=BERLIN),
        )
        with self.assertRaises(NaiveTimestampError):
            CheckStep().apply(broken)

    def test_wrong_type_raises_invariant_error(self) -> None:
        with self.assertRaises(InvariantError):
            CheckStep().apply(datetime(2026, 1, 1, tzinfo=BERLIN))


class TestFormatStep(unittest.TestCase):
    """Stufe 4: Ausgabe."""

    def test_wrong_type_raises_invariant_error(self) -> None:
        with self.assertRaises(InvariantError):
            FormatStep().apply(Conversion(datetime(2026, 1, 1, tzinfo=BERLIN), datetime.now(BERLIN)))

    def test_output_contains_both_zones_and_values(self) -> None:
        original = datetime(2026, 3, 29, 1, 30, tzinfo=BERLIN)
        checked = CheckStep().apply(Conversion(original=original, converted=original.astimezone(NEW_YORK)))
        output = FormatStep().apply(checked)
        self.assertIn("Europe/Berlin", output)
        self.assertIn("America/New_York", output)
        self.assertIn("2026-03-29 01:30:00+01:00", output)
        self.assertIn("2026-03-28 20:30:00-04:00", output)
        self.assertIn("backward", output)
        self.assertIn("-1 day(s)", output)


class TestDstTransitions(unittest.TestCase):
    """DST-/Sommerzeit-Übergänge."""

    def setUp(self) -> None:
        self.pipeline = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
        self.parse = ParseStep(BERLIN)

    def test_spring_forward_gap_resolves_deterministically(self) -> None:
        # 02:30 existiert in Berlin am 29.03.2026 nicht (02:00 -> 03:00).
        # Vertrag: fold=0 => Offset VOR dem Sprung (+01:00), Instant 01:30 UTC.
        parsed = self.parse.apply("2026-03-29T02:30:00")
        self.assertEqual(parsed.utcoffset(), timedelta(hours=1))
        self.assertEqual(parsed.astimezone(timezone.utc).isoformat(), "2026-03-29T01:30:00+00:00")

    def test_fall_back_ambiguous_time_uses_first_occurrence(self) -> None:
        # 02:30 existiert doppelt (CEST und CET); fold=0 => erste (Sommerzeit).
        parsed = self.parse.apply("2026-10-25T02:30:00")
        self.assertEqual(parsed.utcoffset(), timedelta(hours=2))
        self.assertEqual(parsed.tzname(), "CEST")

    def test_same_wall_clock_before_and_after_dst_are_different_instants(self) -> None:
        before = self.parse.apply("2026-03-22T12:00:00")  # CET, +01:00
        after = self.parse.apply("2026-03-30T12:00:00")  # CEST, +02:00
        self.assertEqual(before.astimezone(timezone.utc).isoformat(), "2026-03-22T11:00:00+00:00")
        self.assertEqual(after.astimezone(timezone.utc).isoformat(), "2026-03-30T10:00:00+00:00")
        self.assertNotEqual(before, after)

    def test_dst_boundary_run_reports_shift(self) -> None:
        # EU stellt am 29.03. auf Sommerzeit um, die USA schon am 08.03.
        original = datetime(2026, 3, 29, 1, 30, tzinfo=BERLIN)
        checked = CheckStep().apply(Conversion(original=original, converted=original.astimezone(NEW_YORK)))
        self.assertIs(checked.report.direction, OffsetDirection.BACKWARD)
        self.assertEqual(checked.report.date_shift_days, -1)

    def test_gap_time_survives_the_full_chain(self) -> None:
        # Regression: fold-sensible Operanden (Lücken-Zeit) dürfen die
        # Instant-Invariante nicht brechen — der Stufen-Vergleich läuft
        # über UTC-normalisierte Momente, nicht über nacktes ``==``.
        output = self.pipeline.run("2026-03-29T02:30:00")
        self.assertIn("2026-03-28 21:30:00-04:00", output)
        self.assertIn("backward", output)

    def test_check_accepts_fold_sensitive_same_instant(self) -> None:
        original = datetime(2026, 3, 29, 2, 30, tzinfo=BERLIN)  # Lücke, fold=0
        checked = CheckStep().apply(
            Conversion(original=original, converted=original.astimezone(NEW_YORK))
        )
        self.assertEqual(checked.conversion.converted.isoformat(), "2026-03-28T21:30:00-04:00")


class TestMidnightOverflow(unittest.TestCase):
    """Datumsüberlauf an der Mitternacht."""

    def setUp(self) -> None:
        self.to_new_york = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
        self.to_tokyo = TimestampPipeline.standard("Europe/Berlin", "Asia/Tokyo")

    def test_backward_date_change(self) -> None:
        # Berlin 00:30 (CET) -> New York 18:30 Vortag (EST).
        original = datetime(2026, 1, 10, 0, 30, tzinfo=BERLIN)
        checked = CheckStep().apply(Conversion(original=original, converted=original.astimezone(NEW_YORK)))
        self.assertEqual(checked.conversion.converted.isoformat(), "2026-01-09T18:30:00-05:00")
        self.assertTrue(checked.report.date_changed)
        self.assertEqual(checked.report.date_shift_days, -1)
        self.assertIs(checked.report.direction, OffsetDirection.BACKWARD)

    def test_forward_date_change(self) -> None:
        # Berlin 23:30 (CEST) -> Tokyo 06:30 Folgetag (JST).
        original = datetime(2026, 6, 15, 23, 30, tzinfo=BERLIN)
        checked = CheckStep().apply(Conversion(original=original, converted=original.astimezone(TOKYO)))
        self.assertEqual(checked.conversion.converted.isoformat(), "2026-06-16T06:30:00+09:00")
        self.assertTrue(checked.report.date_changed)
        self.assertEqual(checked.report.date_shift_days, 1)
        self.assertIs(checked.report.direction, OffsetDirection.FORWARD)

    def test_no_date_change_when_same_day(self) -> None:
        original = datetime(2026, 6, 15, 12, 0, tzinfo=BERLIN)
        checked = CheckStep().apply(Conversion(original=original, converted=original.astimezone(NEW_YORK)))
        self.assertFalse(checked.report.date_changed)
        self.assertEqual(checked.report.date_shift_days, 0)


class TestOffsetDirection(unittest.TestCase):
    """Enum-Urdfall: gleiche Zone => EQUIVALENT."""

    def test_same_zone_is_equivalent(self) -> None:
        original = datetime(2026, 6, 15, 12, 0, tzinfo=BERLIN)
        checked = CheckStep().apply(Conversion(original=original, converted=original.astimezone(BERLIN)))
        self.assertIs(checked.report.direction, OffsetDirection.EQUIVALENT)
        self.assertEqual(checked.report.offset_delta, timedelta(0))


class TestTimestampPipelineEndToEnd(unittest.TestCase):
    """Vollständige Kette parse -> convert -> check -> format."""

    def test_stage_names(self) -> None:
        pipeline = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
        self.assertEqual(pipeline.stage_names, ("parse", "convert", "check", "format"))

    def test_empty_pipeline_rejected(self) -> None:
        with self.assertRaises(ValueError):
            TimestampPipeline([])

    def test_dst_transition_output(self) -> None:
        output = TimestampPipeline.standard("Europe/Berlin", "America/New_York").run(
            "2026-03-29T01:30:00"
        )
        self.assertIn("2026-03-28 20:30:00-04:00", output)
        self.assertIn("EDT", output)
        self.assertIn("backward", output)

    def test_midnight_overflow_output(self) -> None:
        output = TimestampPipeline.standard("Europe/Berlin", "Asia/Tokyo").run("2026-06-15T23:30:00")
        self.assertIn("2026-06-16 06:30:00+09:00", output)
        self.assertIn("+1 day(s)", output)

    def test_empty_input_surfaces_through_pipeline(self) -> None:
        pipeline = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
        with self.assertRaises(EmptyInputError):
            pipeline.run("")

    def test_malformed_input_surfaces_through_pipeline(self) -> None:
        pipeline = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
        with self.assertRaises(MalformedTimestampError):
            pipeline.run("gestern")

    def test_all_errors_share_pipeline_base(self) -> None:
        for error in (
            EmptyInputError(),
            MalformedTimestampError("x"),
            UnknownZoneError("Gotham"),
            NaiveTimestampError(datetime(2026, 1, 1)),
            InvariantError("test", "detail"),
        ):
            self.assertIsInstance(error, PipelineError)


class TestReportTypes(unittest.TestCase):
    """TransitionReport ist ein valider, eingefrorener Daten-Typ."""

    def test_report_is_frozen(self) -> None:
        report = TransitionReport(
            source_offset=timedelta(hours=1),
            target_offset=timedelta(hours=2),
            offset_delta=timedelta(hours=1),
            direction=OffsetDirection.FORWARD,
            source_dst=False,
            target_dst=True,
            date_changed=False,
            date_shift_days=0,
        )
        with self.assertRaises(Exception):  # FrozenInstanceError
            report.date_shift_days = 5  # type: ignore[misc]


if __name__ == "__main__":
    unittest.main()
