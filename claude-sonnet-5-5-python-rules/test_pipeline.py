"""Tests of the timezone pipeline. Expected values are computed by hand, not taken from the code."""

from __future__ import annotations

import unittest
from datetime import UTC, datetime
from zoneinfo import ZoneInfo

from tzpipeline import (
    AmbiguousLocalTimeError,
    ConversionRequest,
    EmptyInputError,
    GapPolicy,
    InvalidTimestampError,
    InvalidTimeZoneError,
    NonexistentLocalTimeError,
    OffsetZoneMismatchError,
    OverlapPolicy,
    PipelineError,
    ResultValidationError,
    StageInputError,
    TimestampRangeError,
    convert_timestamp,
)
from tzpipeline.models import ConvertedTime, ResolvedInstant, ValidatedInput
from tzpipeline.stages import (
    InputValidationStage,
    ResultVerificationStage,
    SourceResolutionStage,
    ZoneConversionStage,
)

BERLIN = "Europe/Berlin"


class HappyPathTest(unittest.TestCase):
    def test_winter_berlin_to_new_york(self) -> None:
        result = convert_timestamp("2026-01-15 10:00", BERLIN, "America/New_York")
        self.assertEqual(result.instant_utc, "2026-01-15T09:00:00Z")
        self.assertEqual(result.target_local, "2026-01-15T04:00:00-05:00")
        self.assertEqual(result.target_offset_seconds, -5 * 3600)
        self.assertEqual(result.date_shift_days, 0)

    def test_half_hour_zone(self) -> None:
        result = convert_timestamp("2026-01-15T12:00:00", "UTC", "Asia/Kolkata")
        self.assertEqual(result.target_local, "2026-01-15T17:30:00+05:30")

    def test_explicit_offset_matching_zone_is_accepted(self) -> None:
        result = convert_timestamp("2026-07-01T12:00:00+02:00", BERLIN, "UTC")
        self.assertEqual(result.instant_utc, "2026-07-01T10:00:00Z")

    def test_z_suffix_with_utc_source(self) -> None:
        result = convert_timestamp("2026-07-01T12:00:00Z", "UTC", BERLIN)
        self.assertEqual(result.target_local, "2026-07-01T14:00:00+02:00")

    def test_same_zone_is_identity(self) -> None:
        result = convert_timestamp("2026-06-01 08:15", BERLIN, BERLIN)
        self.assertEqual(result.source_local, result.target_local)


class InvalidZoneTest(unittest.TestCase):
    def test_unknown_target_zone(self) -> None:
        with self.assertRaises(InvalidTimeZoneError) as ctx:
            convert_timestamp("2026-01-01 10:00", BERLIN, "Mars/Olympus_Mons")
        self.assertEqual(ctx.exception.field, "target_zone")
        self.assertEqual(ctx.exception.value, "Mars/Olympus_Mons")
        self.assertEqual(ctx.exception.stage, "validate-input")

    def test_unknown_source_zone(self) -> None:
        with self.assertRaises(InvalidTimeZoneError) as ctx:
            convert_timestamp("2026-01-01 10:00", "Nowhere/City", "UTC")
        self.assertEqual(ctx.exception.field, "source_zone")

    def test_offset_is_not_a_zone(self) -> None:
        with self.assertRaises(InvalidTimeZoneError):
            convert_timestamp("2026-01-01 10:00", "+01:00", "UTC")

    def test_path_like_and_directory_names_rejected(self) -> None:
        for key in ("../etc/passwd", "/etc/localtime", "Europe", "Europe/"):
            with self.subTest(key=key), self.assertRaises(InvalidTimeZoneError):
                convert_timestamp("2026-01-01 10:00", key, "UTC")


class EmptyInputTest(unittest.TestCase):
    def test_empty_timestamp(self) -> None:
        for text in ("", "   "):
            with self.subTest(text=text), self.assertRaises(EmptyInputError) as ctx:
                convert_timestamp(text, BERLIN, "UTC")
            self.assertEqual(ctx.exception.field, "timestamp")

    def test_empty_zones(self) -> None:
        with self.assertRaises(EmptyInputError) as source:
            convert_timestamp("2026-01-01 10:00", "", "UTC")
        self.assertEqual(source.exception.field, "source_zone")
        with self.assertRaises(EmptyInputError) as target:
            convert_timestamp("2026-01-01 10:00", BERLIN, " ")
        self.assertEqual(target.exception.field, "target_zone")


class InvalidTimestampTest(unittest.TestCase):
    def test_malformed_shapes(self) -> None:
        for text in ("gestern", "2026-01-01", "2026-01-01T10", "20260101T1000", "2026-1-1 10:00"):
            with self.subTest(text=text), self.assertRaises(InvalidTimestampError):
                convert_timestamp(text, BERLIN, "UTC")

    def test_impossible_calendar_values(self) -> None:
        for text in ("2026-02-30 10:00", "2026-13-01 10:00", "2026-01-01 24:00", "2026-01-01 10:60"):
            with self.subTest(text=text), self.assertRaises(InvalidTimestampError):
                convert_timestamp(text, BERLIN, "UTC")

    def test_leap_day_valid_only_in_leap_year(self) -> None:
        self.assertEqual(convert_timestamp("2028-02-29 12:00", "UTC", "UTC").instant_utc, "2028-02-29T12:00:00Z")
        with self.assertRaises(InvalidTimestampError):
            convert_timestamp("2027-02-29 12:00", "UTC", "UTC")

    def test_offset_contradicting_zone_rejected(self) -> None:
        with self.assertRaises(OffsetZoneMismatchError):
            convert_timestamp("2026-07-01T12:00:00+01:00", BERLIN, "UTC")  # in July +02:00


class DstTransitionTest(unittest.TestCase):
    """Berlin: spring forward 2026-03-29 02:00 -> 03:00; fall back 2026-10-25 03:00 -> 02:00."""

    def test_gap_rejected_by_default(self) -> None:
        with self.assertRaises(NonexistentLocalTimeError) as ctx:
            convert_timestamp("2026-03-29 02:30", BERLIN, "UTC")
        self.assertEqual(ctx.exception.stage, "resolve-source")

    def test_gap_shift_forward(self) -> None:
        result = convert_timestamp("2026-03-29 02:30", BERLIN, "UTC", gap_policy=GapPolicy.SHIFT_FORWARD)
        self.assertEqual(result.source_local, "2026-03-29T03:30:00+02:00")
        self.assertEqual(result.instant_utc, "2026-03-29T01:30:00Z")

    def test_overlap_rejected_by_default(self) -> None:
        with self.assertRaises(AmbiguousLocalTimeError):
            convert_timestamp("2026-10-25 02:30", BERLIN, "UTC")

    def test_overlap_earliest_and_latest_differ_by_one_hour(self) -> None:
        early = convert_timestamp("2026-10-25 02:30", BERLIN, "UTC", overlap_policy=OverlapPolicy.EARLIEST)
        late = convert_timestamp("2026-10-25 02:30", BERLIN, "UTC", overlap_policy=OverlapPolicy.LATEST)
        self.assertEqual(early.instant_utc, "2026-10-25T00:30:00Z")
        self.assertEqual(late.instant_utc, "2026-10-25T01:30:00Z")
        self.assertEqual(early.source_local, "2026-10-25T02:30:00+02:00")
        self.assertEqual(late.source_local, "2026-10-25T02:30:00+01:00")

    def test_explicit_offset_disambiguates_overlap(self) -> None:
        result = convert_timestamp("2026-10-25T02:30:00+01:00", BERLIN, "UTC")
        self.assertEqual(result.instant_utc, "2026-10-25T01:30:00Z")

    def test_times_next_to_transition_are_unambiguous(self) -> None:
        self.assertEqual(convert_timestamp("2026-03-29 01:59", BERLIN, "UTC").instant_utc, "2026-03-29T00:59:00Z")
        self.assertEqual(convert_timestamp("2026-03-29 03:00", BERLIN, "UTC").instant_utc, "2026-03-29T01:00:00Z")
        self.assertEqual(convert_timestamp("2026-10-25 03:00", BERLIN, "UTC").instant_utc, "2026-10-25T02:00:00Z")

    def test_target_side_transition_uses_offset_at_that_moment(self) -> None:
        # 00:30Z lies before, 01:30Z after the fall-back (source UTC, target Berlin)
        before = convert_timestamp("2026-10-25 00:30", "UTC", BERLIN)
        after = convert_timestamp("2026-10-25 01:30", "UTC", BERLIN)
        self.assertEqual(before.target_local, "2026-10-25T02:30:00+02:00")
        self.assertEqual(after.target_local, "2026-10-25T02:30:00+01:00")

    def test_fixed_24_hours_across_fall_back_is_25_wall_clock_hours(self) -> None:
        start = convert_timestamp("2026-10-25 00:00", BERLIN, "UTC")
        end = convert_timestamp("2026-10-26 00:00", BERLIN, "UTC")
        gap = datetime.fromisoformat(end.instant_utc) - datetime.fromisoformat(start.instant_utc)
        self.assertEqual(gap.total_seconds(), 25 * 3600)

    def test_southern_hemisphere_gap(self) -> None:
        # Sydney: 2026-10-04 02:00 -> 03:00
        with self.assertRaises(NonexistentLocalTimeError):
            convert_timestamp("2026-10-04 02:30", "Australia/Sydney", "UTC")

    def test_gap_at_midnight(self) -> None:
        # Santiago: 2026-09-06 00:00 -> 01:00, there is no 00:30 there
        with self.assertRaises(NonexistentLocalTimeError):
            convert_timestamp("2026-09-06 00:30", "America/Santiago", "UTC")


class MidnightOverflowTest(unittest.TestCase):
    def test_new_year_rolls_forward(self) -> None:
        result = convert_timestamp("2026-12-31 23:30", BERLIN, "Asia/Tokyo")
        self.assertEqual(result.target_local, "2027-01-01T07:30:00+09:00")
        self.assertEqual(result.date_shift_days, 1)

    def test_rolls_backward_across_month_end(self) -> None:
        result = convert_timestamp("2026-03-01 02:00", "Asia/Tokyo", "America/Los_Angeles")
        self.assertEqual(result.target_local, "2026-02-28T09:00:00-08:00")
        self.assertEqual(result.date_shift_days, -1)

    def test_leap_day_rollover(self) -> None:
        result = convert_timestamp("2028-02-29 23:00", "UTC", "Pacific/Auckland")
        self.assertEqual(result.target_local, "2028-03-01T12:00:00+13:00")
        self.assertEqual(result.date_shift_days, 1)

    def test_exact_midnight_in_target(self) -> None:
        result = convert_timestamp("2026-06-01 22:00", "UTC", BERLIN)
        self.assertEqual(result.target_local, "2026-06-02T00:00:00+02:00")
        self.assertEqual(result.date_shift_days, 1)

    def test_datetime_range_overflow_is_typed(self) -> None:
        with self.assertRaises(TimestampRangeError):
            convert_timestamp("0001-01-01 00:00", "UTC", "America/New_York")
        with self.assertRaises(TimestampRangeError):
            convert_timestamp("9999-12-31 23:59", "UTC", "Asia/Tokyo")


class StageContractTest(unittest.TestCase):
    """Every stage validates its own input, even when the chain before it already secured it."""

    def test_resolve_rejects_aware_wall_time(self) -> None:
        bad = ValidatedInput(
            wall_time=datetime(2026, 1, 1, tzinfo=UTC), offset=None,
            source_zone=ZoneInfo("UTC"), target_zone=ZoneInfo("UTC"),
            gap_policy=GapPolicy.REJECT, overlap_policy=OverlapPolicy.REJECT,
        )
        with self.assertRaises(StageInputError):
            SourceResolutionStage()(bad)

    def test_convert_rejects_non_utc_instant(self) -> None:
        bad = ResolvedInstant(
            instant=datetime(2026, 1, 1, tzinfo=ZoneInfo(BERLIN)),
            source_local=datetime(2026, 1, 1, tzinfo=ZoneInfo(BERLIN)),
            target_zone=ZoneInfo("UTC"),
        )
        with self.assertRaises(StageInputError):
            ZoneConversionStage()(bad)

    def test_verify_rejects_naive_value(self) -> None:
        bad = ConvertedTime(
            instant=datetime(2026, 1, 1, tzinfo=UTC),
            source_local=datetime(2026, 1, 1, tzinfo=UTC),
            target_local=datetime(2026, 1, 1),
        )
        with self.assertRaises(StageInputError):
            ResultVerificationStage()(bad)

    def test_verify_detects_wrong_result(self) -> None:
        instant = datetime(2026, 1, 1, 12, tzinfo=UTC)
        wrong = ConvertedTime(
            instant=instant,
            source_local=instant.astimezone(ZoneInfo(BERLIN)),
            target_local=datetime(2026, 1, 1, 12, tzinfo=ZoneInfo("Asia/Tokyo")),  # 12:00 JST != 12:00Z
        )
        with self.assertRaises(ResultValidationError):
            ResultVerificationStage()(wrong)

    def test_validation_stage_alone(self) -> None:
        validated = InputValidationStage()(ConversionRequest("2026-01-01 10:00", BERLIN, "UTC"))
        self.assertIsNone(validated.wall_time.tzinfo)
        self.assertIsNone(validated.offset)

    def test_all_errors_share_base_class(self) -> None:
        with self.assertRaises(PipelineError):
            convert_timestamp("", BERLIN, "UTC")


if __name__ == "__main__":
    unittest.main()
