"""The whole chain: required cases of the task, stage order, independence from the process zone."""

from __future__ import annotations

import os
import time
import unittest
from datetime import UTC, datetime
from typing import ClassVar

from tzpipeline import (
    AmbiguousWallClockError,
    EmptyInputError,
    FormattedResult,
    GapPolicy,
    InputField,
    InvalidTimeZoneError,
    NonexistentWallClockError,
    OverlapPolicy,
    Pipeline,
    RawInput,
    Resolution,
    ResultCheck,
    ResultCheckError,
    Stage,
    StageName,
    build_pipeline,
)
from tzpipeline.model import ConvertedTime, LocalizedTime
from tzpipeline.stages import FormatStage, LocalizeStage, ParseStage, VerifyStage


def _run(
    wall_clock: str,
    source_zone: str,
    target_zone: str,
    *,
    gap_policy: GapPolicy = GapPolicy.REJECT,
    overlap_policy: OverlapPolicy = OverlapPolicy.REJECT,
) -> FormattedResult:
    pipeline = build_pipeline(gap_policy=gap_policy, overlap_policy=overlap_policy)
    return pipeline.run(RawInput(wall_clock, source_zone, target_zone))


class InvalidTimeZoneAcceptanceTest(unittest.TestCase):
    def test_invalid_source_zone_stops_the_pipeline_at_parse(self) -> None:
        with self.assertRaises(InvalidTimeZoneError) as caught:
            _run("2026-07-14T09:30", "Europe/Atlantis", "UTC")
        self.assertIs(caught.exception.stage, StageName.PARSE)
        self.assertIs(caught.exception.field, InputField.SOURCE_ZONE)
        self.assertEqual(caught.exception.value, "Europe/Atlantis")

    def test_invalid_target_zone_stops_the_pipeline_at_parse(self) -> None:
        with self.assertRaises(InvalidTimeZoneError) as caught:
            _run("2026-07-14T09:30", "Europe/Berlin", "CEST")
        self.assertIs(caught.exception.field, InputField.TARGET_ZONE)
        self.assertEqual(caught.exception.value, "CEST")


class DstTransitionAcceptanceTest(unittest.TestCase):
    def test_spring_gap_is_rejected_without_a_policy(self) -> None:
        with self.assertRaises(NonexistentWallClockError) as caught:
            _run("2026-03-29T02:30", "Europe/Berlin", "America/New_York")
        self.assertIs(caught.exception.stage, StageName.LOCALIZE)

    def test_spring_gap_with_shift_forward(self) -> None:
        result = _run(
            "2026-03-29T02:30",
            "Europe/Berlin",
            "America/New_York",
            gap_policy=GapPolicy.SHIFT_FORWARD,
        )
        self.assertEqual(result.source, "2026-03-29T03:30:00+02:00[Europe/Berlin]")
        self.assertEqual(result.target, "2026-03-28T21:30:00-04:00[America/New_York]")
        self.assertEqual(result.instant_utc, "2026-03-29T01:30:00Z")
        self.assertIs(result.resolution, Resolution.SHIFTED_OUT_OF_GAP)

    def test_autumn_overlap_is_rejected_without_a_choice(self) -> None:
        with self.assertRaises(AmbiguousWallClockError):
            _run("2026-10-25T02:30", "Europe/Berlin", "Asia/Tokyo")

    def test_autumn_overlap_resolved_by_policy_or_offset(self) -> None:
        cases = (
            ("2026-10-25T02:30", OverlapPolicy.EARLIER, "2026-10-25T09:30:00+09:00[Asia/Tokyo]"),
            ("2026-10-25T02:30", OverlapPolicy.LATER, "2026-10-25T10:30:00+09:00[Asia/Tokyo]"),
            (
                "2026-10-25T02:30+02:00",
                OverlapPolicy.REJECT,
                "2026-10-25T09:30:00+09:00[Asia/Tokyo]",
            ),
            (
                "2026-10-25T02:30+01:00",
                OverlapPolicy.REJECT,
                "2026-10-25T10:30:00+09:00[Asia/Tokyo]",
            ),
        )
        for wall_clock, policy, expected in cases:
            with self.subTest(wall_clock=wall_clock, policy=policy):
                result = _run(wall_clock, "Europe/Berlin", "Asia/Tokyo", overlap_policy=policy)
                self.assertEqual(result.target, expected)

    def test_hours_around_the_transition_map_without_gaps_or_doubles(self) -> None:
        # Every half hour UTC on the day of the fall back yields exactly one different Berlin value.
        instants = [
            f"2026-10-24T{hour:02d}:{minute:02d}Z" for hour in range(22, 24) for minute in (0, 30)
        ]
        instants += [
            f"2026-10-25T{hour:02d}:{minute:02d}Z" for hour in range(4) for minute in (0, 30)
        ]
        readings = [_run(text, "UTC", "Europe/Berlin").target for text in instants]
        self.assertEqual(len(set(readings)), len(instants))
        self.assertIn("2026-10-25T02:30:00+02:00[Europe/Berlin]", readings)
        self.assertIn("2026-10-25T02:30:00+01:00[Europe/Berlin]", readings)


class MidnightOverflowAcceptanceTest(unittest.TestCase):
    def test_target_date_moves_with_the_wall_clock(self) -> None:
        cases = (
            ("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo", "2027-01-01T07:30:00+09:00", 1),
            (
                "2026-01-01T00:30",
                "Europe/Berlin",
                "America/Los_Angeles",
                "2025-12-31T15:30:00-08:00",
                -1,
            ),
            (
                "2026-06-15T23:30",
                "Pacific/Pago_Pago",
                "Pacific/Kiritimati",
                "2026-06-17T00:30:00+14:00",
                2,
            ),
            ("2026-03-31T23:00", "UTC", "Asia/Kolkata", "2026-04-01T04:30:00+05:30", 1),
            (
                "2026-07-14T23:59:59",
                "Europe/Berlin",
                "Europe/London",
                "2026-07-14T22:59:59+01:00",
                0,
            ),
        )
        for wall_clock, source_zone, target_zone, expected, day_shift in cases:
            with self.subTest(wall_clock=wall_clock, target_zone=target_zone):
                result = _run(wall_clock, source_zone, target_zone)
                self.assertEqual(result.target, f"{expected}[{target_zone}]")
                self.assertEqual(result.day_shift, day_shift)


class EmptyInputAcceptanceTest(unittest.TestCase):
    def test_every_empty_field_is_rejected_before_anything_is_parsed(self) -> None:
        cases = (
            (RawInput("", "Europe/Berlin", "UTC"), InputField.WALL_CLOCK),
            (RawInput("2026-07-14T09:30", "", "UTC"), InputField.SOURCE_ZONE),
            (RawInput("2026-07-14T09:30", "Europe/Berlin", "   "), InputField.TARGET_ZONE),
        )
        for raw, field in cases:
            with self.subTest(field=field), self.assertRaises(EmptyInputError) as caught:
                build_pipeline().run(raw)
            self.assertIs(caught.exception.field, field)
            self.assertIs(caught.exception.stage, StageName.PARSE)


class ChainTest(unittest.TestCase):
    def test_stages_run_in_the_declared_order(self) -> None:
        self.assertEqual(
            build_pipeline().stage_names,
            (
                StageName.PARSE,
                StageName.LOCALIZE,
                StageName.CONVERT,
                StageName.VERIFY,
                StageName.FORMAT,
            ),
        )

    def test_run_validates_before_it_computes(self) -> None:
        calls: list[str] = []

        class Recording(Stage[int, int]):
            name: ClassVar[StageName] = StageName.CONVERT

            def validate(self, value: int) -> None:
                calls.append(f"validate {value}")
                if value < 0:
                    raise ValueError(value)

            def _compute(self, value: int) -> int:
                calls.append(f"compute {value}")
                return value + 1

        pipeline = Pipeline.start(Recording()).then(Recording())
        self.assertEqual(pipeline.run(1), 3)
        self.assertEqual(calls, ["validate 1", "compute 1", "validate 2", "compute 2"])
        calls.clear()
        with self.assertRaises(ValueError):
            pipeline.run(-1)
        self.assertEqual(calls, ["validate -1"])

    def test_verify_stops_a_wrong_conversion_before_output(self) -> None:
        class CopiesWallClock(Stage[LocalizedTime, ConvertedTime]):
            """Faulty reshape: takes over the wall-clock time instead of converting."""

            name: ClassVar[StageName] = StageName.CONVERT

            def validate(self, value: LocalizedTime) -> None:
                """Deliberately checks nothing."""

            def _compute(self, value: LocalizedTime) -> ConvertedTime:
                return ConvertedTime(
                    source=value.source,
                    target=value.source.replace(tzinfo=value.target_zone),
                    target_zone=value.target_zone,
                    resolution=value.resolution,
                )

        pipeline = (
            Pipeline.start(ParseStage())
            .then(LocalizeStage())
            .then(CopiesWallClock())
            .then(VerifyStage())
            .then(FormatStage())
        )
        with self.assertRaises(ResultCheckError) as caught:
            pipeline.run(RawInput("2026-07-14T09:30", "Europe/Berlin", "America/New_York"))
        self.assertIs(caught.exception.check, ResultCheck.SAME_INSTANT)


@unittest.skipUnless(hasattr(time, "tzset"), "time.tzset gibt es nur auf Unix")
class ProcessZoneIndependenceTest(unittest.TestCase):
    """No path of the pipeline interprets anything in the process zone."""

    def setUp(self) -> None:
        self._saved_tz = os.environ.get("TZ")

    def tearDown(self) -> None:
        if self._saved_tz is None:
            os.environ.pop("TZ", None)
        else:
            os.environ["TZ"] = self._saved_tz
        time.tzset()

    def test_result_is_the_same_under_every_process_zone(self) -> None:
        inputs = (
            RawInput("2026-10-25T02:30+01:00", "Europe/Berlin", "America/New_York"),
            RawInput("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo"),
        )
        results: dict[str, tuple[FormattedResult, ...]] = {}
        for process_zone in ("UTC", "Pacific/Kiritimati", "America/St_Johns", "Europe/Berlin"):
            os.environ["TZ"] = process_zone
            time.tzset()
            results[process_zone] = tuple(build_pipeline().run(raw) for raw in inputs)
        self.assertEqual(len(set(results.values())), 1, results)
        self.assertEqual(results["UTC"][0].instant_utc, "2026-10-25T01:30:00Z")

    def test_process_zone_was_really_switched(self) -> None:
        # Counter-check: without an effective switch the test above would prove nothing.
        os.environ["TZ"] = "Pacific/Kiritimati"
        time.tzset()
        summer_2026 = int(datetime(2026, 7, 14, tzinfo=UTC).timestamp())
        self.assertEqual(time.localtime(summer_2026).tm_gmtoff, 14 * 3600)


if __name__ == "__main__":
    unittest.main()
