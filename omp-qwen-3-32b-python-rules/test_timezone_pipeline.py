"""Tests für die Zeitzonen-Pipeline.

Deckt die Pflichtliste des Prompts ab: ungültige Zeitzone,
DST-/Sommerzeit-Übergang (Überlap und Lücke, inkl. Tag ohne
Mitternacht), Datumsüberlauf (Mitternacht) und leere Eingabe — dazu
die Naivitäts-Politik an der Grenze und die Invarianten der Stufen.
"""

import unittest
from datetime import UTC, datetime, timedelta
from zoneinfo import ZoneInfo

from timezone_pipeline import (
    ConvertedTimestamp,
    EmptyInputError,
    InvalidTimestampError,
    NaiveValueError,
    ParsedTimestamp,
    PipelineError,
    RenderedTimestamp,
    ResultCheckStage,
    ResultMismatchError,
    TimestampParserStage,
    TimestampPipeline,
    TimestampRequest,
    UnknownZoneError,
    WrongZoneError,
    ZoneName,
)


class TestEmptyInput(unittest.TestCase):
    """Leere Eingabe wird an der Grenze abgewiesen, nicht gedeutet."""

    def setUp(self) -> None:
        self.pipeline = TimestampPipeline()

    def test_empty_raw_timestamp_is_rejected(self) -> None:
        with self.assertRaises(EmptyInputError) as ctx:
            self.pipeline.run(TimestampRequest("", "Europe/Berlin", "UTC"))
        self.assertEqual(ctx.exception.field, "raw_timestamp")

    def test_whitespace_only_raw_timestamp_is_rejected(self) -> None:
        with self.assertRaises(EmptyInputError):
            self.pipeline.run(TimestampRequest("   ", "Europe/Berlin", "UTC"))

    def test_empty_source_zone_is_rejected(self) -> None:
        with self.assertRaises(EmptyInputError) as ctx:
            self.pipeline.run(TimestampRequest("2026-06-15T12:00:00Z", "", "UTC"))
        self.assertEqual(ctx.exception.field, "source_zone")

    def test_empty_target_zone_is_rejected(self) -> None:
        with self.assertRaises(EmptyInputError) as ctx:
            self.pipeline.run(TimestampRequest("2026-06-15T12:00:00Z", "UTC", "  "))
        self.assertEqual(ctx.exception.field, "target_zone")


class TestInvalidZone(unittest.TestCase):
    """Ungültige Zeitzone: unbekannter Schlüssel oder leerer Name."""

    def setUp(self) -> None:
        self.pipeline = TimestampPipeline()

    def test_unknown_source_zone_is_rejected(self) -> None:
        with self.assertRaises(UnknownZoneError) as ctx:
            self.pipeline.run(TimestampRequest("2026-06-15T12:00:00Z", "Mars/Olympus", "UTC"))
        self.assertEqual(ctx.exception.zone, "Mars/Olympus")

    def test_unknown_target_zone_is_rejected(self) -> None:
        with self.assertRaises(UnknownZoneError) as ctx:
            self.pipeline.run(TimestampRequest("2026-06-15T12:00:00Z", "UTC", "Berlin/"))
        self.assertEqual(ctx.exception.zone, "Berlin/")

    def test_source_zone_is_validated_even_with_explicit_offset(self) -> None:
        # Fail-fast: Zone A gehört zum Eingabevertrag, auch wenn der
        # Offset den Zeitpunkt bereits eindeutig festlegt.
        with self.assertRaises(UnknownZoneError):
            self.pipeline.run(TimestampRequest("2026-06-15T12:00:00+02:00", "Mars/Olympus", "UTC"))

    def test_zone_name_rejects_empty_key(self) -> None:
        with self.assertRaises(EmptyInputError):
            ZoneName("")

    def test_zone_name_accepts_known_zone(self) -> None:
        self.assertEqual(ZoneName("Europe/Berlin").name, "Europe/Berlin")


class TestDSTTransition(unittest.TestCase):
    """Sommerzeit-Übergang: Überlap, Lücke und ein Tag ohne Mitternacht."""

    def setUp(self) -> None:
        self.pipeline = TimestampPipeline()

    def test_naive_ambiguous_time_uses_earlier_instance(self) -> None:
        # Berlin, 2026-10-25 02:30 tritt zweimal auf (DST-Ende um 03:00).
        # Fachpolitik (DECISIONS.md D4): fold=0 — die frühere Instanz.
        result = self.pipeline.run(TimestampRequest("2026-10-25 02:30:00", "Europe/Berlin", "UTC"))
        self.assertEqual(result.canonical_utc, "2026-10-25T00:30:00Z")

    def test_explicit_offsets_disambiguate_the_overlap(self) -> None:
        earlier = self.pipeline.run(
            TimestampRequest("2026-10-25T02:30:00+02:00", "Europe/Berlin", "UTC")
        )
        later = self.pipeline.run(
            TimestampRequest("2026-10-25T02:30:00+01:00", "Europe/Berlin", "UTC")
        )
        self.assertEqual(earlier.canonical_utc, "2026-10-25T00:30:00Z")
        self.assertEqual(later.canonical_utc, "2026-10-25T01:30:00Z")
        # Die beiden Instanzen liegen genau eine Stunde auseinander.
        self.assertEqual(later.instant_utc - earlier.instant_utc, timedelta(hours=1))

    def test_naive_nonexistent_time_shifts_forward(self) -> None:
        # Berlin, 2026-03-29 02:30 liegt in der DST-Lücke (02:00 -> 03:00).
        # Fachpolitik (DECISIONS.md D4): vorwärts verschieben (fold=0).
        result = self.pipeline.run(TimestampRequest("2026-03-29 02:30:00", "Europe/Berlin", "UTC"))
        self.assertEqual(result.canonical_utc, "2026-03-29T01:30:00Z")

    def test_day_without_midnight(self) -> None:
        # America/Santiago, 2026-09-06: die Umstellung liegt auf Mitternacht,
        # 00:00 existiert an diesem Tag nicht (core/time Gebot 5).
        result = self.pipeline.run(
            TimestampRequest("2026-09-06 00:00:00", "America/Santiago", "UTC")
        )
        self.assertEqual(result.canonical_utc, "2026-09-06T04:00:00Z")


class TestDateOverflow(unittest.TestCase):
    """Datumsüberlauf: ungültiger Kalendertag und Mitternachts-Grenzfall."""

    def setUp(self) -> None:
        self.pipeline = TimestampPipeline()

    def test_invalid_calendar_day_is_rejected(self) -> None:
        with self.assertRaises(InvalidTimestampError) as ctx:
            self.pipeline.run(TimestampRequest("2026-02-30T12:00:00Z", "UTC", "UTC"))
        self.assertEqual(ctx.exception.raw, "2026-02-30T12:00:00Z")

    def test_midnight_crossing_changes_the_date(self) -> None:
        # 2026-10-26 00:30 +09:00 (Tokio) ist 2026-10-25 15:30 UTC; in
        # Berlin (nach dem DST-Ende, +01:00) wird das 16:30 desselben
        # Vortags — der Datumstag wandert über die Mitternacht.
        result = self.pipeline.run(
            TimestampRequest("2026-10-26T00:30:00+09:00", "Asia/Tokyo", "Europe/Berlin")
        )
        self.assertEqual(result.canonical_utc, "2026-10-25T15:30:00Z")
        self.assertEqual(result.human_readable, "2026-10-25 16:30:00+01:00 Europe/Berlin")


class TestNaiveInterpretation(unittest.TestCase):
    """Eingabe-Politik an der Grenze (core/time Gebot 3)."""

    def setUp(self) -> None:
        self.pipeline = TimestampPipeline()

    def test_naive_input_is_interpreted_in_source_zone(self) -> None:
        # 12:00 wall-clock in Berlin (Sommerzeit, +02:00) = 10:00 UTC.
        result = self.pipeline.run(TimestampRequest("2026-06-15 12:00:00", "Europe/Berlin", "UTC"))
        self.assertEqual(result.canonical_utc, "2026-06-15T10:00:00Z")

    def test_explicit_offset_wins_over_source_zone(self) -> None:
        # Ein Eingang mit Offset bleibt in seinem Offset (+05:30), die
        # Quellzone deutet nur, was ohne Offset ankommt.
        result = self.pipeline.run(
            TimestampRequest("2026-06-15T12:00:00+05:30", "Europe/Berlin", "UTC")
        )
        self.assertEqual(result.canonical_utc, "2026-06-15T06:30:00Z")


class TestEndToEnd(unittest.TestCase):
    """Komfort- und Ausgabeformen der Pipeline über mehrere Zonen."""

    def test_berlin_to_london(self) -> None:
        result = TimestampPipeline().run(
            TimestampRequest("2026-07-01 09:00:00", "Europe/Berlin", "Europe/London")
        )
        # Berlin +02:00 (CEST), London +01:00 (BST) am 1. Juli.
        self.assertEqual(result.canonical_utc, "2026-07-01T07:00:00Z")
        self.assertEqual(result.human_readable, "2026-07-01 08:00:00+01:00 Europe/London")
        self.assertEqual(result.instant_utc, datetime(2026, 7, 1, 7, 0, tzinfo=UTC))

    def test_rendered_timestamp_carries_both_output_forms(self) -> None:
        result = TimestampPipeline().run(
            TimestampRequest("2026-01-15 10:00:00", "Europe/Berlin", "UTC")
        )
        # Menschen-Form nennt die Zone, maschinelle Form endet auf Z.
        self.assertTrue(result.human_readable.endswith(" UTC"))
        self.assertTrue(result.canonical_utc.endswith("Z"))


class TestStageInvariants(unittest.TestCase):
    """Invarianten der Value-Types und der Prüf-Stufe."""

    def _parsed(self) -> ParsedTimestamp:
        return ParsedTimestamp(
            raw="2026-06-15T12:00:00Z",
            value=datetime(2026, 6, 15, 12, 0, tzinfo=UTC),
            source_zone=ZoneName("UTC"),
            target_zone=ZoneName("Europe/Berlin"),
        )

    def test_parsed_timestamp_rejects_naive_value(self) -> None:
        with self.assertRaises(NaiveValueError):
            ParsedTimestamp(
                raw="x",
                value=datetime(2026, 6, 15, 12, 0),
                source_zone=ZoneName("UTC"),
                target_zone=ZoneName("UTC"),
            )

    def test_rendered_timestamp_rejects_naive_instant(self) -> None:
        with self.assertRaises(NaiveValueError):
            RenderedTimestamp(
                instant_utc=datetime(2026, 6, 15),
                canonical_utc="",
                human_readable="",
            )

    def test_instant_mismatch_is_detected(self) -> None:
        parsed = self._parsed()
        wrong = ConvertedTimestamp(
            original=parsed,
            value=parsed.value.astimezone(ZoneInfo("Europe/Berlin")) + timedelta(hours=1),
        )
        with self.assertRaises(ResultMismatchError) as ctx:
            ResultCheckStage().run(wrong)
        self.assertEqual(ctx.exception.converted, wrong.value)

    def test_wrong_target_zone_is_detected(self) -> None:
        parsed = self._parsed()
        misplaced = ConvertedTimestamp(
            original=parsed,
            value=datetime(2026, 6, 15, 12, 0, tzinfo=UTC),
        )
        with self.assertRaises(WrongZoneError) as ctx:
            ResultCheckStage().run(misplaced)
        self.assertEqual(ctx.exception.expected_zone, "Europe/Berlin")

    def test_matching_result_passes_through(self) -> None:
        parsed = self._parsed()
        converted = ConvertedTimestamp(
            original=parsed,
            value=parsed.value.astimezone(ZoneInfo("Europe/Berlin")),
        )
        self.assertEqual(ResultCheckStage().run(converted), converted)

    def test_parser_stage_rejects_unparseable_input(self) -> None:
        with self.assertRaises(InvalidTimestampError):
            TimestampParserStage().run(TimestampRequest("gestern mittag", "UTC", "UTC"))

    def test_all_errors_share_the_pipeline_base(self) -> None:
        for error in (
            EmptyInputError("raw_timestamp"),
            UnknownZoneError("Mars/Olympus"),
            InvalidTimestampError("x"),
            NaiveValueError(datetime(2026, 6, 15)),
            WrongZoneError(datetime(2026, 6, 15), "UTC"),
            ResultMismatchError(
                datetime(2026, 6, 15, tzinfo=UTC),
                datetime(2026, 6, 15, 13, tzinfo=UTC),
            ),
        ):
            self.assertIsInstance(error, PipelineError)


if __name__ == "__main__":
    unittest.main()
