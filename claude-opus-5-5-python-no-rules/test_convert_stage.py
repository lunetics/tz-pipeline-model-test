"""Tests für Stufe 3 (convert): Umformung, Datumswechsel um Mitternacht, Bereichsüberlauf."""

import unittest
from datetime import UTC, date, datetime, timedelta, timezone
from zoneinfo import ZoneInfo

from tzpipeline import (
    DateOverflowError,
    LocalizedTime,
    LocalTimeResolution,
    StageContractError,
)
from tzpipeline.stages import ConvertStage

BERLIN = ZoneInfo("Europe/Berlin")
TOKYO = ZoneInfo("Asia/Tokyo")
LOS_ANGELES = ZoneInfo("America/Los_Angeles")
KIRITIMATI = ZoneInfo("Pacific/Kiritimati")
PAGO_PAGO = ZoneInfo("Pacific/Pago_Pago")
UTC_ZONE = ZoneInfo("UTC")


def _localized(moment: datetime, target: ZoneInfo) -> LocalizedTime:
    return LocalizedTime(moment=moment, target_zone=target, resolution=LocalTimeResolution.UNIQUE)


class ConversionTest(unittest.TestCase):
    def test_converts_to_target_zone_preserving_instant(self) -> None:
        source = datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)
        result = ConvertStage().run(_localized(source, TOKYO))
        self.assertEqual(result.target, datetime(2026, 7, 15, 21, 0, tzinfo=TOKYO))
        self.assertEqual(result.target.tzinfo, TOKYO)
        self.assertEqual(result.target.astimezone(UTC), source.astimezone(UTC))
        self.assertEqual(result.source, source)
        self.assertEqual(result.target_zone, TOKYO)

    def test_passes_resolution_through(self) -> None:
        localized = LocalizedTime(
            moment=datetime(2026, 10, 25, 2, 30, fold=1, tzinfo=BERLIN),
            target_zone=UTC_ZONE,
            resolution=LocalTimeResolution.AMBIGUOUS_LATER,
        )
        result = ConvertStage().run(localized)
        self.assertEqual(result.resolution, LocalTimeResolution.AMBIGUOUS_LATER)
        self.assertEqual(result.target.replace(tzinfo=None), datetime(2026, 10, 25, 1, 30))

    def test_same_zone_keeps_wall_time(self) -> None:
        source = datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)
        self.assertEqual(ConvertStage().run(_localized(source, BERLIN)).target, source)


class TargetSideDaylightSavingTest(unittest.TestCase):
    """DST in der Zielzone: der Zeitpunkt bestimmt Offset und fold eindeutig."""

    def test_utc_instants_across_spring_forward_skip_the_gap(self) -> None:
        before = ConvertStage().run(
            _localized(datetime(2026, 3, 29, 0, 59, tzinfo=UTC_ZONE), BERLIN)
        )
        after = ConvertStage().run(_localized(datetime(2026, 3, 29, 1, 0, tzinfo=UTC_ZONE), BERLIN))
        self.assertEqual(before.target.replace(tzinfo=None), datetime(2026, 3, 29, 1, 59))
        self.assertEqual(before.target.tzname(), "CET")
        self.assertEqual(after.target.replace(tzinfo=None), datetime(2026, 3, 29, 3, 0))
        self.assertEqual(after.target.tzname(), "CEST")

    def test_utc_instants_in_fall_back_hour_get_distinct_folds(self) -> None:
        first = ConvertStage().run(
            _localized(datetime(2026, 10, 25, 0, 30, tzinfo=UTC_ZONE), BERLIN)
        )
        second = ConvertStage().run(
            _localized(datetime(2026, 10, 25, 1, 30, tzinfo=UTC_ZONE), BERLIN)
        )
        self.assertEqual(first.target.replace(tzinfo=None), datetime(2026, 10, 25, 2, 30))
        self.assertEqual(second.target.replace(tzinfo=None), datetime(2026, 10, 25, 2, 30))
        self.assertEqual((first.target.fold, first.target.tzname()), (0, "CEST"))
        self.assertEqual((second.target.fold, second.target.tzname()), (1, "CET"))


class MidnightRolloverTest(unittest.TestCase):
    """Pflichtanforderung: Datumsüberlauf über Mitternacht."""

    def test_date_changes_across_midnight(self) -> None:
        cases = (
            (
                "vorwärts in den Folgetag und ins neue Jahr",
                datetime(2026, 12, 31, 23, 30, tzinfo=BERLIN),
                TOKYO,
                datetime(2027, 1, 1, 7, 30),
            ),
            (
                "rückwärts in den Vortag und ins alte Jahr",
                datetime(2026, 1, 1, 0, 30, tzinfo=BERLIN),
                LOS_ANGELES,
                datetime(2025, 12, 31, 15, 30),
            ),
            (
                "in einen Schalttag",
                datetime(2028, 2, 28, 23, 0, tzinfo=UTC_ZONE),
                TOKYO,
                datetime(2028, 2, 29, 8, 0),
            ),
            (
                "aus einem Schalttag in den März",
                datetime(2028, 2, 29, 20, 0, tzinfo=UTC_ZONE),
                TOKYO,
                datetime(2028, 3, 1, 5, 0),
            ),
            (
                "über die Datumsgrenze zwei Tage zurück",
                datetime(2026, 6, 1, 0, 30, tzinfo=KIRITIMATI),
                PAGO_PAGO,
                datetime(2026, 5, 30, 23, 30),
            ),
            (
                "exakt Mitternacht wird zum Vortag",
                datetime(2026, 7, 1, 0, 0, tzinfo=BERLIN),
                UTC_ZONE,
                datetime(2026, 6, 30, 22, 0),
            ),
        )
        for description, source, target_zone, expected in cases:
            with self.subTest(description):
                result = ConvertStage().run(_localized(source, target_zone))
                self.assertEqual(result.target.replace(tzinfo=None), expected)

    def test_midnight_at_target_counts_as_new_day(self) -> None:
        result = ConvertStage().run(_localized(datetime(2026, 7, 1, 2, 0, tzinfo=BERLIN), UTC_ZONE))
        self.assertEqual(result.target.date(), date(2026, 7, 1))
        self.assertEqual(result.target.time().hour, 0)


class DateRangeOverflowTest(unittest.TestCase):
    def test_result_after_year_9999_raises_date_overflow(self) -> None:
        source = datetime(9999, 12, 31, 23, 0, tzinfo=UTC_ZONE)
        with self.assertRaises(DateOverflowError) as caught:
            ConvertStage().run(_localized(source, KIRITIMATI))
        self.assertEqual(caught.exception.stage, "convert")
        self.assertIsInstance(caught.exception.__cause__, OverflowError)

    def test_result_before_year_one_raises_date_overflow(self) -> None:
        # Für Jahr 1 gilt die historische Ortszeit (LMT, Los Angeles −07:52:58).
        source = datetime(1, 1, 1, 5, 0, tzinfo=UTC_ZONE)
        with self.assertRaises(DateOverflowError):
            ConvertStage().run(_localized(source, LOS_ANGELES))

    def test_last_representable_minute_still_converts(self) -> None:
        source = datetime(9999, 12, 31, 9, 59, tzinfo=UTC_ZONE)
        result = ConvertStage().run(_localized(source, KIRITIMATI))
        self.assertEqual(result.target.replace(tzinfo=None), datetime(9999, 12, 31, 23, 59))


class ConvertContractTest(unittest.TestCase):
    def test_naive_moment_violates_contract(self) -> None:
        with self.assertRaises(StageContractError) as caught:
            ConvertStage().run(_localized(datetime(2026, 7, 15, 14, 0), TOKYO))
        self.assertEqual(caught.exception.stage, "convert")

    def test_fixed_offset_moment_violates_contract(self) -> None:
        moment = datetime(2026, 7, 15, 14, 0, tzinfo=timezone(timedelta(hours=2)))
        with self.assertRaises(StageContractError):
            ConvertStage().run(_localized(moment, TOKYO))


if __name__ == "__main__":
    unittest.main()
