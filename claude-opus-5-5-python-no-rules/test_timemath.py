"""Tests of the pure time helper functions."""

import unittest
from datetime import UTC, datetime, timedelta
from zoneinfo import ZoneInfo

from tzpipeline.timemath import (
    format_utc_offset,
    is_aware,
    round_trips,
    utc_epoch_microseconds,
    utc_offset_of,
    zone_of,
)

BERLIN = ZoneInfo("Europe/Berlin")
TOKYO = ZoneInfo("Asia/Tokyo")
LOS_ANGELES = ZoneInfo("America/Los_Angeles")


class FormatUtcOffsetTest(unittest.TestCase):
    def test_formats_typical_and_unusual_offsets(self) -> None:
        cases = (
            (timedelta(0), "+00:00"),
            (timedelta(hours=2), "+02:00"),
            (timedelta(hours=-4), "-04:00"),
            (timedelta(hours=5, minutes=45), "+05:45"),  # Nepal
            (-timedelta(hours=3, minutes=30), "-03:30"),  # Newfoundland
            (timedelta(hours=14), "+14:00"),
            (timedelta(minutes=53, seconds=28), "+00:53:28"),  # Berlin LMT
        )
        for offset, expected in cases:
            with self.subTest(offset=offset):
                self.assertEqual(format_utc_offset(offset), expected)

    def test_historic_lmt_offset_from_zoneinfo(self) -> None:
        old = datetime(1880, 1, 1, tzinfo=BERLIN)
        self.assertEqual(format_utc_offset(utc_offset_of(old)), "+00:53:28")


class AwarenessTest(unittest.TestCase):
    def test_is_aware_and_zone_of(self) -> None:
        naive = datetime(2026, 1, 1)
        fixed = datetime(2026, 1, 1, tzinfo=UTC)
        zoned = datetime(2026, 1, 1, tzinfo=BERLIN)
        self.assertFalse(is_aware(naive))
        self.assertTrue(is_aware(fixed))
        self.assertTrue(is_aware(zoned))
        self.assertIsNone(zone_of(naive))
        self.assertIsNone(zone_of(fixed))
        self.assertIs(zone_of(zoned), BERLIN)

    def test_utc_offset_of_rejects_naive(self) -> None:
        with self.assertRaises(ValueError):
            utc_offset_of(datetime(2026, 1, 1))


class UtcEpochMicrosecondsTest(unittest.TestCase):
    def test_same_instant_in_different_zones_is_equal(self) -> None:
        utc = datetime(2026, 7, 15, 12, 0, tzinfo=UTC)
        self.assertEqual(
            utc_epoch_microseconds(utc), utc_epoch_microseconds(utc.astimezone(BERLIN))
        )

    def test_distinguishes_fold_in_same_zone(self) -> None:
        first = datetime(2026, 10, 25, 2, 30, fold=0, tzinfo=BERLIN)
        second = datetime(2026, 10, 25, 2, 30, fold=1, tzinfo=BERLIN)
        difference = utc_epoch_microseconds(second) - utc_epoch_microseconds(first)
        self.assertEqual(difference, 3_600_000_000)

    def test_does_not_overflow_at_range_limits(self) -> None:
        # Year 1 uses the historic local time (LMT): Tokyo +09:18:59,
        # so UTC would lie before year 1. At the range end Los Angeles −08:00 applies.
        earliest = datetime.min.replace(tzinfo=TOKYO)
        self.assertLess(utc_epoch_microseconds(earliest), 0)
        latest = datetime.max.replace(tzinfo=LOS_ANGELES)  # UTC would lie after year 9999
        self.assertGreater(
            utc_epoch_microseconds(latest), utc_epoch_microseconds(datetime.max.replace(tzinfo=UTC))
        )


class RoundTripsTest(unittest.TestCase):
    def test_existing_times_round_trip(self) -> None:
        self.assertTrue(round_trips(datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)))
        self.assertTrue(round_trips(datetime(2026, 10, 25, 2, 30, fold=0, tzinfo=BERLIN)))
        self.assertTrue(round_trips(datetime(2026, 10, 25, 2, 30, fold=1, tzinfo=BERLIN)))

    def test_gap_time_does_not_round_trip(self) -> None:
        self.assertFalse(round_trips(datetime(2026, 3, 29, 2, 30, tzinfo=BERLIN)))

    def test_superfluous_fold_does_not_round_trip(self) -> None:
        self.assertFalse(round_trips(datetime(2026, 7, 15, 14, 0, fold=1, tzinfo=BERLIN)))

    def test_rejects_naive_datetime(self) -> None:
        with self.assertRaises(ValueError):
            round_trips(datetime(2026, 7, 15, 14, 0))

    def test_raises_overflow_beyond_range(self) -> None:
        with self.assertRaises(OverflowError):
            round_trips(datetime.min.replace(tzinfo=TOKYO))


if __name__ == "__main__":
    unittest.main()
