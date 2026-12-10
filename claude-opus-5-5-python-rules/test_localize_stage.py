"""Stage 2 — localize: DST gap, DST overlap, offset as choice, value range."""

from __future__ import annotations

import unittest
from datetime import UTC, date, datetime, time, timedelta
from zoneinfo import ZoneInfo

from tzpipeline import (
    AmbiguousWallClockError,
    DateRangeError,
    GapPolicy,
    NonexistentWallClockError,
    OffsetMismatchError,
    OverlapPolicy,
    Resolution,
    StageName,
)
from tzpipeline.model import ParsedInput, WallClockTime
from tzpipeline.stages import LocalizeStage

BERLIN = ZoneInfo("Europe/Berlin")


def _parsed(
    calendar_date: date,
    time_of_day: time,
    zone: ZoneInfo = BERLIN,
    stated_offset: timedelta | None = None,
) -> ParsedInput:
    return ParsedInput(
        wall_clock=WallClockTime(calendar_date, time_of_day),
        stated_offset=stated_offset,
        source_zone=zone,
        target_zone=ZoneInfo("UTC"),
    )


# Berlin 2026: spring forward 29.03. 02:00 → 03:00, fall back 25.10. 03:00 → 02:00.
SPRING_GAP = _parsed(date(2026, 3, 29), time(2, 30))
AUTUMN_OVERLAP = _parsed(date(2026, 10, 25), time(2, 30))


class UniqueReadingTest(unittest.TestCase):
    def test_ordinary_wall_clock_has_exactly_one_reading(self) -> None:
        localized = LocalizeStage().run(_parsed(date(2026, 7, 14), time(9, 30)))
        self.assertEqual(localized.instant, datetime(2026, 7, 14, 7, 30, tzinfo=UTC))
        self.assertEqual(localized.source.utcoffset(), timedelta(hours=2))
        self.assertIs(localized.resolution, Resolution.UNIQUE)

    def test_matching_offset_is_accepted(self) -> None:
        parsed = _parsed(date(2026, 1, 15), time(10, 0), stated_offset=timedelta(hours=1))
        localized = LocalizeStage().run(parsed)
        self.assertEqual(localized.instant, datetime(2026, 1, 15, 9, 0, tzinfo=UTC))
        self.assertIs(localized.resolution, Resolution.UNIQUE)

    def test_offset_of_another_zone_is_rejected(self) -> None:
        parsed = _parsed(date(2026, 1, 15), time(10, 0), stated_offset=timedelta(0))
        with self.assertRaises(OffsetMismatchError) as caught:
            LocalizeStage().run(parsed)
        self.assertEqual(caught.exception.stated, timedelta(0))
        self.assertEqual(caught.exception.valid, (timedelta(hours=1),))
        self.assertEqual(caught.exception.zone_key, "Europe/Berlin")


class DstGapTest(unittest.TestCase):
    def test_gap_is_rejected_by_default(self) -> None:
        with self.assertRaises(NonexistentWallClockError) as caught:
            LocalizeStage().run(SPRING_GAP)
        self.assertEqual(caught.exception.calendar_date, date(2026, 3, 29))
        self.assertEqual(caught.exception.time_of_day, time(2, 30))
        self.assertEqual(caught.exception.zone_key, "Europe/Berlin")
        self.assertIs(caught.exception.stage, StageName.LOCALIZE)

    def test_shift_forward_moves_by_the_length_of_the_gap(self) -> None:
        localized = LocalizeStage(gap_policy=GapPolicy.SHIFT_FORWARD).run(SPRING_GAP)
        self.assertEqual(localized.source.time(), time(3, 30))
        self.assertEqual(localized.source.utcoffset(), timedelta(hours=2))
        self.assertEqual(localized.instant, datetime(2026, 3, 29, 1, 30, tzinfo=UTC))
        self.assertIs(localized.resolution, Resolution.SHIFTED_OUT_OF_GAP)

    def test_stated_offset_does_not_make_a_gap_reading_valid(self) -> None:
        for offset in (timedelta(hours=1), timedelta(hours=2)):
            parsed = _parsed(date(2026, 3, 29), time(2, 30), stated_offset=offset)
            with self.subTest(offset=offset), self.assertRaises(NonexistentWallClockError):
                LocalizeStage(gap_policy=GapPolicy.SHIFT_FORWARD).run(parsed)

    def test_day_without_midnight(self) -> None:
        # Santiago springs forward at 00:00 to 01:00 on 06.09.2026: 00:00 does not exist on that day.
        santiago = ZoneInfo("America/Santiago")
        parsed = _parsed(date(2026, 9, 6), time(0, 0), zone=santiago)
        with self.assertRaises(NonexistentWallClockError):
            LocalizeStage().run(parsed)
        shifted = LocalizeStage(gap_policy=GapPolicy.SHIFT_FORWARD).run(parsed)
        self.assertEqual(shifted.source.isoformat(), "2026-09-06T01:00:00-03:00")

    def test_half_hour_gap(self) -> None:
        # Lord Howe switches by only 30 minutes: 02:00 → 02:30.
        parsed = _parsed(date(2026, 10, 4), time(2, 15), zone=ZoneInfo("Australia/Lord_Howe"))
        shifted = LocalizeStage(gap_policy=GapPolicy.SHIFT_FORWARD).run(parsed)
        self.assertEqual(shifted.source.isoformat(), "2026-10-04T02:45:00+11:00")


class DstOverlapTest(unittest.TestCase):
    def test_overlap_is_rejected_by_default_and_names_both_offsets(self) -> None:
        with self.assertRaises(AmbiguousWallClockError) as caught:
            LocalizeStage().run(AUTUMN_OVERLAP)
        self.assertEqual(caught.exception.offsets, (timedelta(hours=2), timedelta(hours=1)))
        self.assertEqual(caught.exception.zone_key, "Europe/Berlin")

    def test_policy_selects_earlier_or_later_instance(self) -> None:
        cases = (
            (
                OverlapPolicy.EARLIER,
                datetime(2026, 10, 25, 0, 30, tzinfo=UTC),
                Resolution.EARLIER_OF_OVERLAP,
            ),
            (
                OverlapPolicy.LATER,
                datetime(2026, 10, 25, 1, 30, tzinfo=UTC),
                Resolution.LATER_OF_OVERLAP,
            ),
        )
        for policy, instant, resolution in cases:
            with self.subTest(policy=policy):
                localized = LocalizeStage(overlap_policy=policy).run(AUTUMN_OVERLAP)
                self.assertEqual(localized.instant, instant)
                self.assertIs(localized.resolution, resolution)
                self.assertEqual(localized.source.time(), time(2, 30))

    def test_the_two_instances_lie_one_hour_apart(self) -> None:
        earlier = LocalizeStage(overlap_policy=OverlapPolicy.EARLIER).run(AUTUMN_OVERLAP)
        later = LocalizeStage(overlap_policy=OverlapPolicy.LATER).run(AUTUMN_OVERLAP)
        self.assertEqual(later.instant - earlier.instant, timedelta(hours=1))

    def test_stated_offset_selects_the_instance_and_beats_the_policy(self) -> None:
        cases = (
            (timedelta(hours=2), datetime(2026, 10, 25, 0, 30, tzinfo=UTC)),
            (timedelta(hours=1), datetime(2026, 10, 25, 1, 30, tzinfo=UTC)),
        )
        for offset, instant in cases:
            parsed = _parsed(date(2026, 10, 25), time(2, 30), stated_offset=offset)
            with self.subTest(offset=offset):
                localized = LocalizeStage(overlap_policy=OverlapPolicy.EARLIER).run(parsed)
                self.assertEqual(localized.instant, instant)
                self.assertIs(localized.resolution, Resolution.OFFSET_SELECTED)

    def test_offset_matching_neither_instance_is_rejected(self) -> None:
        parsed = _parsed(date(2026, 10, 25), time(2, 30), stated_offset=timedelta(hours=3))
        with self.assertRaises(OffsetMismatchError) as caught:
            LocalizeStage(overlap_policy=OverlapPolicy.LATER).run(parsed)
        self.assertEqual(caught.exception.valid, (timedelta(hours=2), timedelta(hours=1)))

    def test_half_hour_overlap(self) -> None:
        parsed = _parsed(date(2026, 4, 5), time(1, 45), zone=ZoneInfo("Australia/Lord_Howe"))
        with self.assertRaises(AmbiguousWallClockError) as caught:
            LocalizeStage().run(parsed)
        self.assertEqual(
            caught.exception.offsets, (timedelta(hours=11), timedelta(hours=10, minutes=30))
        )


class DateRangeTest(unittest.TestCase):
    def test_rejects_wall_clock_at_the_edge_of_the_representable_range(self) -> None:
        for calendar_date in (date(1, 1, 1), date(9999, 12, 31)):
            parsed = _parsed(calendar_date, time(12, 0), zone=ZoneInfo("UTC"))
            with (
                self.subTest(calendar_date=calendar_date),
                self.assertRaises(DateRangeError) as caught,
            ):
                LocalizeStage().run(parsed)
            self.assertIs(caught.exception.stage, StageName.LOCALIZE)

    def test_accepts_the_innermost_convertible_days(self) -> None:
        for calendar_date in (date(1, 1, 2), date(9999, 12, 30)):
            parsed = _parsed(calendar_date, time(12, 0), zone=ZoneInfo("Pacific/Kiritimati"))
            with self.subTest(calendar_date=calendar_date):
                localized = LocalizeStage().run(parsed)
                self.assertEqual(localized.source.date(), calendar_date)


if __name__ == "__main__":
    unittest.main()
