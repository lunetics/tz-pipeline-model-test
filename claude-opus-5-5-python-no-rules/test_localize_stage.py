"""Tests für Stufe 2 (localize): Sommerzeit-Lücken, doppelte Stunden, Offsets."""

import unittest
from datetime import UTC, datetime, timedelta
from zoneinfo import ZoneInfo

from tzpipeline import (
    AmbiguousLocalTimeError,
    AmbiguousTimePolicy,
    DateOverflowError,
    LocalTimeError,
    LocalTimeResolution,
    NonexistentLocalTimeError,
    NonexistentTimePolicy,
    OffsetMismatchError,
    ParsedRequest,
    StageContractError,
)
from tzpipeline.stages import LocalizeStage

BERLIN = ZoneInfo("Europe/Berlin")
NEW_YORK = ZoneInfo("America/New_York")
SYDNEY = ZoneInfo("Australia/Sydney")
LORD_HOWE = ZoneInfo("Australia/Lord_Howe")
APIA = ZoneInfo("Pacific/Apia")
DUBLIN = ZoneInfo("Europe/Dublin")  # tzdata modelliert hier "negative Sommerzeit"
TOKYO = ZoneInfo("Asia/Tokyo")
UTC_ZONE = ZoneInfo("UTC")

HOUR = timedelta(hours=1)


def _parsed(wall_time: datetime, zone: ZoneInfo, offset: timedelta | None = None) -> ParsedRequest:
    return ParsedRequest(
        wall_time=wall_time, utc_offset=offset, source_zone=zone, target_zone=UTC_ZONE
    )


class UniqueLocalTimeTest(unittest.TestCase):
    def test_normal_time_gets_zone_and_offset(self) -> None:
        result = LocalizeStage().run(_parsed(datetime(2026, 7, 15, 14, 0), BERLIN))
        self.assertEqual(result.moment.tzinfo, BERLIN)
        self.assertEqual(result.moment.utcoffset(), 2 * HOUR)
        self.assertEqual(result.resolution, LocalTimeResolution.UNIQUE)
        self.assertEqual(result.target_zone, UTC_ZONE)

    def test_times_just_around_the_gap_are_unique(self) -> None:
        stage = LocalizeStage()
        before = stage.run(_parsed(datetime(2026, 3, 29, 1, 59, 59), BERLIN))
        after = stage.run(_parsed(datetime(2026, 3, 29, 3, 0), BERLIN))
        self.assertEqual(before.moment.utcoffset(), HOUR)
        self.assertEqual(after.moment.utcoffset(), 2 * HOUR)
        # Subtraktion bei gleicher tzinfo rechnet mit Wanduhrzeiten (1:00:01) –
        # der echte Abstand ergibt sich erst über UTC.
        real_gap = after.moment.astimezone(UTC) - before.moment.astimezone(UTC)
        self.assertEqual(real_gap, timedelta(seconds=1))


class DaylightSavingGapTest(unittest.TestCase):
    """Pflichtanforderung DST: Ortszeiten, die bei der Vorstellung entfallen."""

    GAPS = (
        ("Berlin, letzter Sonntag im März", datetime(2026, 3, 29, 2, 30), BERLIN),
        ("New York, zweiter Sonntag im März", datetime(2026, 3, 8, 2, 30), NEW_YORK),
        ("Sydney, Südhalbkugel im Oktober", datetime(2026, 10, 4, 2, 30), SYDNEY),
        ("Lord Howe, nur 30 Minuten Lücke", datetime(2026, 10, 4, 2, 15), LORD_HOWE),
        ("Samoa 2011, ganzer Tag übersprungen", datetime(2011, 12, 30, 12, 0), APIA),
        ("Dublin, negative Sommerzeit in tzdata", datetime(2026, 3, 29, 1, 30), DUBLIN),
    )

    def test_gap_raises_by_default(self) -> None:
        for description, wall_time, zone in self.GAPS:
            with self.subTest(description):
                with self.assertRaises(NonexistentLocalTimeError) as caught:
                    LocalizeStage().run(_parsed(wall_time, zone))
                error = caught.exception
                self.assertEqual(error.wall_time, wall_time)
                self.assertEqual(error.zone_key, zone.key)
                self.assertLess(error.offset_before, error.offset_after)
                self.assertEqual(error.stage, "localize")

    def test_gap_error_reports_offsets(self) -> None:
        with self.assertRaises(NonexistentLocalTimeError) as caught:
            LocalizeStage().run(_parsed(datetime(2026, 3, 29, 2, 30), BERLIN))
        self.assertEqual(caught.exception.offset_before, HOUR)
        self.assertEqual(caught.exception.offset_after, 2 * HOUR)
        self.assertIn("UTC+01:00 → UTC+02:00", caught.exception.message)

    def test_shift_forward_moves_by_gap_length(self) -> None:
        expected = {
            "Berlin, letzter Sonntag im März": datetime(2026, 3, 29, 3, 30),
            "New York, zweiter Sonntag im März": datetime(2026, 3, 8, 3, 30),
            "Sydney, Südhalbkugel im Oktober": datetime(2026, 10, 4, 3, 30),
            "Lord Howe, nur 30 Minuten Lücke": datetime(2026, 10, 4, 2, 45),
            "Samoa 2011, ganzer Tag übersprungen": datetime(2011, 12, 31, 12, 0),
            "Dublin, negative Sommerzeit in tzdata": datetime(2026, 3, 29, 2, 30),
        }
        stage = LocalizeStage(nonexistent=NonexistentTimePolicy.SHIFT_FORWARD)
        for description, wall_time, zone in self.GAPS:
            with self.subTest(description):
                result = stage.run(_parsed(wall_time, zone))
                self.assertEqual(result.moment.replace(tzinfo=None), expected[description])
                self.assertEqual(result.moment.tzinfo, zone)
                self.assertEqual(result.resolution, LocalTimeResolution.GAP_SHIFTED_FORWARD)

    def test_shifted_moment_is_a_real_instant(self) -> None:
        stage = LocalizeStage(nonexistent=NonexistentTimePolicy.SHIFT_FORWARD)
        result = stage.run(_parsed(datetime(2026, 3, 29, 2, 30), BERLIN))
        self.assertEqual(result.moment.astimezone(UTC), datetime(2026, 3, 29, 1, 30, tzinfo=UTC))

    def test_ambiguous_policy_does_not_affect_gaps(self) -> None:
        stage = LocalizeStage(ambiguous=AmbiguousTimePolicy.LATER)
        with self.assertRaises(NonexistentLocalTimeError):
            stage.run(_parsed(datetime(2026, 3, 29, 2, 30), BERLIN))


class DaylightSavingAmbiguityTest(unittest.TestCase):
    """Pflichtanforderung DST: Ortszeiten, die bei der Rückstellung doppelt vorkommen."""

    AMBIGUOUS = (
        ("Berlin, letzter Sonntag im Oktober", datetime(2026, 10, 25, 2, 30), BERLIN),
        ("New York, erster Sonntag im November", datetime(2026, 11, 1, 1, 30), NEW_YORK),
        ("Sydney, Südhalbkugel im April", datetime(2026, 4, 5, 2, 30), SYDNEY),
    )

    def test_ambiguous_time_raises_by_default(self) -> None:
        for description, wall_time, zone in self.AMBIGUOUS:
            with self.subTest(description):
                with self.assertRaises(AmbiguousLocalTimeError) as caught:
                    LocalizeStage().run(_parsed(wall_time, zone))
                error = caught.exception
                self.assertEqual(error.wall_time, wall_time)
                self.assertEqual(error.zone_key, zone.key)
                self.assertGreater(error.offset_before, error.offset_after)

    def test_earlier_policy_picks_first_occurrence(self) -> None:
        stage = LocalizeStage(ambiguous=AmbiguousTimePolicy.EARLIER)
        result = stage.run(_parsed(datetime(2026, 10, 25, 2, 30), BERLIN))
        self.assertEqual(result.moment.fold, 0)
        self.assertEqual(result.moment.utcoffset(), 2 * HOUR)
        self.assertEqual(result.moment.tzname(), "CEST")
        self.assertEqual(result.resolution, LocalTimeResolution.AMBIGUOUS_EARLIER)

    def test_later_policy_picks_second_occurrence(self) -> None:
        stage = LocalizeStage(ambiguous=AmbiguousTimePolicy.LATER)
        result = stage.run(_parsed(datetime(2026, 10, 25, 2, 30), BERLIN))
        self.assertEqual(result.moment.fold, 1)
        self.assertEqual(result.moment.utcoffset(), HOUR)
        self.assertEqual(result.moment.tzname(), "CET")
        self.assertEqual(result.resolution, LocalTimeResolution.AMBIGUOUS_LATER)

    def test_both_occurrences_are_one_hour_apart(self) -> None:
        wall_time = datetime(2026, 10, 25, 2, 30)
        earlier = LocalizeStage(ambiguous=AmbiguousTimePolicy.EARLIER).run(
            _parsed(wall_time, BERLIN)
        )
        later = LocalizeStage(ambiguous=AmbiguousTimePolicy.LATER).run(_parsed(wall_time, BERLIN))
        self.assertEqual(later.moment.astimezone(UTC) - earlier.moment.astimezone(UTC), HOUR)

    def test_nonexistent_policy_does_not_affect_ambiguity(self) -> None:
        stage = LocalizeStage(nonexistent=NonexistentTimePolicy.SHIFT_FORWARD)
        with self.assertRaises(AmbiguousLocalTimeError):
            stage.run(_parsed(datetime(2026, 10, 25, 2, 30), BERLIN))

    def test_dst_errors_share_a_common_base(self) -> None:
        with self.assertRaises(LocalTimeError):
            LocalizeStage().run(_parsed(datetime(2026, 10, 25, 2, 30), BERLIN))


class ExplicitOffsetTest(unittest.TestCase):
    def test_offset_disambiguates_repeated_hour(self) -> None:
        wall_time = datetime(2026, 10, 25, 2, 30)
        summer = LocalizeStage().run(_parsed(wall_time, BERLIN, offset=2 * HOUR))
        winter = LocalizeStage().run(_parsed(wall_time, BERLIN, offset=HOUR))
        self.assertEqual(summer.moment.fold, 0)
        self.assertEqual(winter.moment.fold, 1)
        self.assertEqual(summer.moment.replace(tzinfo=None), wall_time)
        self.assertEqual(winter.moment.replace(tzinfo=None), wall_time)
        self.assertEqual(summer.resolution, LocalTimeResolution.OFFSET_DISAMBIGUATED)
        self.assertEqual(winter.resolution, LocalTimeResolution.OFFSET_DISAMBIGUATED)

    def test_matching_offset_on_normal_time_is_unique(self) -> None:
        result = LocalizeStage().run(_parsed(datetime(2026, 7, 15, 14, 0), BERLIN, 2 * HOUR))
        self.assertEqual(result.resolution, LocalTimeResolution.UNIQUE)
        self.assertEqual(result.moment.tzinfo, BERLIN)

    def test_offset_not_matching_zone_is_rejected(self) -> None:
        with self.assertRaises(OffsetMismatchError) as caught:
            LocalizeStage().run(_parsed(datetime(2026, 7, 15, 14, 0), BERLIN, HOUR))
        self.assertEqual(caught.exception.given_offset, HOUR)
        self.assertEqual(caught.exception.zone_offset, 2 * HOUR)

    def test_offset_cannot_make_a_gap_time_exist(self) -> None:
        for offset in (HOUR, 2 * HOUR):
            with self.subTest(offset=offset), self.assertRaises(OffsetMismatchError):
                LocalizeStage().run(_parsed(datetime(2026, 3, 29, 2, 30), BERLIN, offset))

    def test_utc_offset_zero_in_utc_zone(self) -> None:
        result = LocalizeStage().run(_parsed(datetime(2026, 7, 15, 14, 0), UTC_ZONE, timedelta(0)))
        self.assertEqual(result.moment, datetime(2026, 7, 15, 14, 0, tzinfo=UTC))


class LocalizeRangeAndContractTest(unittest.TestCase):
    def test_wall_time_before_year_one_in_utc_raises_date_overflow(self) -> None:
        # 0001-01-01 01:00 in Tokio (UTC+9) wäre UTC 0000-12-31 16:00.
        with self.assertRaises(DateOverflowError) as caught:
            LocalizeStage().run(_parsed(datetime(1, 1, 1, 1, 0), TOKYO))
        self.assertIsInstance(caught.exception.__cause__, OverflowError)
        self.assertEqual(caught.exception.stage, "localize")

    def test_explicit_offset_overflow_raises_date_overflow(self) -> None:
        with self.assertRaises(DateOverflowError):
            LocalizeStage().run(_parsed(datetime(9999, 12, 31, 23, 0), UTC_ZONE, -2 * HOUR))

    def test_aware_wall_time_violates_contract(self) -> None:
        aware = datetime(2026, 7, 15, 14, 0, tzinfo=UTC)
        with self.assertRaises(StageContractError) as caught:
            LocalizeStage().run(_parsed(aware, BERLIN))
        self.assertEqual(caught.exception.stage, "localize")


if __name__ == "__main__":
    unittest.main()
