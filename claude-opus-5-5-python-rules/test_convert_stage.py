"""Stage 3 — convert: the same instant in the target zone, across midnight and transitions."""

from __future__ import annotations

import unittest
from datetime import UTC, datetime, timedelta
from zoneinfo import ZoneInfo

from tzpipeline import DateRangeError, Resolution, StageName
from tzpipeline.model import LocalizedTime
from tzpipeline.stages import ConvertStage


def _localized(source: datetime, target_zone: str) -> LocalizedTime:
    return LocalizedTime(
        source=source, target_zone=ZoneInfo(target_zone), resolution=Resolution.UNIQUE
    )


class ConversionTest(unittest.TestCase):
    def test_same_instant_in_the_target_zone(self) -> None:
        source = datetime(2026, 7, 14, 9, 30, tzinfo=ZoneInfo("Europe/Berlin"))
        converted = ConvertStage().run(_localized(source, "America/New_York"))
        self.assertEqual(converted.target.isoformat(), "2026-07-14T03:30:00-04:00")
        self.assertEqual(converted.target.astimezone(UTC), source.astimezone(UTC))
        self.assertEqual(converted.target_zone, ZoneInfo("America/New_York"))

    def test_midnight_overflow_into_the_next_day_and_year(self) -> None:
        source = datetime(2026, 12, 31, 23, 30, tzinfo=ZoneInfo("Europe/Berlin"))
        converted = ConvertStage().run(_localized(source, "Asia/Tokyo"))
        self.assertEqual(converted.target.isoformat(), "2027-01-01T07:30:00+09:00")

    def test_midnight_overflow_into_the_previous_day_and_year(self) -> None:
        source = datetime(2026, 1, 1, 0, 30, tzinfo=ZoneInfo("Europe/Berlin"))
        converted = ConvertStage().run(_localized(source, "America/Los_Angeles"))
        self.assertEqual(converted.target.isoformat(), "2025-12-31T15:30:00-08:00")

    def test_leap_day_is_reached_and_left(self) -> None:
        forward = datetime(2028, 2, 28, 22, 0, tzinfo=ZoneInfo("America/New_York"))
        self.assertEqual(
            ConvertStage().run(_localized(forward, "Asia/Tokyo")).target.isoformat(),
            "2028-02-29T12:00:00+09:00",
        )
        backward = datetime(2028, 3, 1, 1, 0, tzinfo=ZoneInfo("Europe/Berlin"))
        self.assertEqual(
            ConvertStage().run(_localized(backward, "America/Chicago")).target.isoformat(),
            "2028-02-29T18:00:00-06:00",
        )

    def test_target_never_lands_in_the_dst_gap_of_the_target_zone(self) -> None:
        # New York springs forward from 02:00 to 03:00 on 08.03.2026; Berlin stays at +01:00.
        berlin = ZoneInfo("Europe/Berlin")
        before = ConvertStage().run(
            _localized(datetime(2026, 3, 8, 7, 30, tzinfo=berlin), "America/New_York")
        )
        after = ConvertStage().run(
            _localized(datetime(2026, 3, 8, 8, 30, tzinfo=berlin), "America/New_York")
        )
        self.assertEqual(before.target.isoformat(), "2026-03-08T01:30:00-05:00")
        self.assertEqual(after.target.isoformat(), "2026-03-08T03:30:00-04:00")
        # One hour on the time axis, two hours on the clock in New York.
        self.assertEqual(
            after.target.astimezone(UTC) - before.target.astimezone(UTC), timedelta(hours=1)
        )

    def test_both_instances_of_the_target_overlap_keep_their_offset(self) -> None:
        # New York falls back from 02:00 to 01:00 on 01.11.2026: 01:30 occurs twice.
        berlin = ZoneInfo("Europe/Berlin")
        first = ConvertStage().run(
            _localized(datetime(2026, 11, 1, 6, 30, tzinfo=berlin), "America/New_York")
        )
        second = ConvertStage().run(
            _localized(datetime(2026, 11, 1, 7, 30, tzinfo=berlin), "America/New_York")
        )
        self.assertEqual(first.target.isoformat(), "2026-11-01T01:30:00-04:00")
        self.assertEqual(second.target.isoformat(), "2026-11-01T01:30:00-05:00")
        self.assertNotEqual(first.target.astimezone(UTC), second.target.astimezone(UTC))

    def test_conversion_does_not_follow_the_source_zone_rules(self) -> None:
        # On the day of the Berlin fall back: 00:30Z and 01:30Z both show 02:30 in Berlin.
        for hour, expected in ((0, "2026-10-25T09:30:00+09:00"), (1, "2026-10-25T10:30:00+09:00")):
            source = datetime(2026, 10, 25, hour, 30, tzinfo=UTC).astimezone(
                ZoneInfo("Europe/Berlin")
            )
            with self.subTest(hour=hour):
                converted = ConvertStage().run(_localized(source, "Asia/Tokyo"))
                self.assertEqual(converted.target.isoformat(), expected)


class DateRangeTest(unittest.TestCase):
    def test_rejects_source_outside_the_convertible_range(self) -> None:
        cases = (
            datetime(9999, 12, 31, 10, 0, tzinfo=ZoneInfo("UTC")),
            datetime(1, 1, 1, 12, 0, tzinfo=ZoneInfo("UTC")),
            # Here the instant would already overflow: 23:00-08:00 is 07:00Z in year 10000.
            datetime(9999, 12, 31, 23, 0, tzinfo=ZoneInfo("America/Los_Angeles")),
        )
        for source in cases:
            with self.subTest(source=source), self.assertRaises(DateRangeError) as caught:
                ConvertStage().run(_localized(source, "Pacific/Kiritimati"))
            self.assertIs(caught.exception.stage, StageName.CONVERT)
            self.assertEqual(caught.exception.value, source.isoformat())

    def test_rejects_instant_outside_the_range_although_the_source_is_inside(self) -> None:
        source = datetime(9999, 12, 30, 20, 0, tzinfo=ZoneInfo("America/Los_Angeles"))
        with self.assertRaises(DateRangeError) as caught:
            ConvertStage().run(_localized(source, "Pacific/Kiritimati"))
        self.assertEqual(caught.exception.value, "9999-12-31T04:00:00+00:00")


if __name__ == "__main__":
    unittest.main()
