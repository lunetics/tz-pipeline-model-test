"""Tests der Verkettung (Pipeline-Mechanik) und End-to-End-Szenarien der Standard-Pipeline."""

import unittest
from dataclasses import FrozenInstanceError
from datetime import datetime
from typing import ClassVar

from tzpipeline import (
    AmbiguousLocalTimeError,
    AmbiguousTimePolicy,
    ConversionRequest,
    DateOverflowError,
    EmptyInputError,
    InputError,
    InvalidTimestampError,
    InvalidTimezoneError,
    LocalTimeError,
    LocalTimeResolution,
    NonexistentLocalTimeError,
    NonexistentTimePolicy,
    Pipeline,
    PipelineError,
    Stage,
    build_pipeline,
)

# --------------------------------------------------------------------------
# Hilfsstufen für die Mechanik-Tests
# --------------------------------------------------------------------------


class RecordingStage(Stage[list[str], list[str]]):
    """Hängt ihren Namen an und protokolliert validate/compute in einem gemeinsamen Log."""

    name: ClassVar[str] = "recording"

    def __init__(self, label: str, log: list[str]) -> None:
        self.label = label
        self.log = log

    def validate(self, data: list[str]) -> None:
        self.log.append(f"{self.label}.validate")

    def compute(self, data: list[str]) -> list[str]:
        self.log.append(f"{self.label}.compute")
        return [*data, self.label]


class RejectingStage(Stage[list[str], list[str]]):
    name: ClassVar[str] = "rejecting"

    def __init__(self, log: list[str]) -> None:
        self.log = log

    def validate(self, data: list[str]) -> None:
        self.log.append("rejecting.validate")
        raise InputError("abgelehnt")

    def compute(self, data: list[str]) -> list[str]:  # pragma: no cover - darf nie laufen
        self.log.append("rejecting.compute")
        return data


class BuggyStage(Stage[list[str], list[str]]):
    name: ClassVar[str] = "buggy"

    def validate(self, data: list[str]) -> None:
        pass

    def compute(self, data: list[str]) -> list[str]:
        raise ZeroDivisionError("Programmierfehler")


class LengthStage(Stage[list[str], int]):
    name: ClassVar[str] = "length"

    def validate(self, data: list[str]) -> None:
        pass

    def compute(self, data: list[str]) -> int:
        return len(data)


class StageTemplateTest(unittest.TestCase):
    def test_validate_runs_before_compute(self) -> None:
        log: list[str] = []
        RecordingStage("a", log).run([])
        self.assertEqual(log, ["a.validate", "a.compute"])

    def test_failed_validation_skips_compute(self) -> None:
        log: list[str] = []
        with self.assertRaises(InputError):
            RejectingStage(log).run([])
        self.assertEqual(log, ["rejecting.validate"])

    def test_pipeline_error_is_annotated_with_stage_name(self) -> None:
        with self.assertRaises(InputError) as caught:
            RejectingStage([]).run([])
        self.assertEqual(caught.exception.stage, "rejecting")
        self.assertEqual(str(caught.exception), "[rejecting] abgelehnt")

    def test_existing_stage_annotation_is_not_overwritten(self) -> None:
        error = InputError("innen")
        error.stage = "inner"

        class Wrapper(Stage[None, None]):
            name: ClassVar[str] = "outer"

            def validate(self, data: None) -> None:
                raise error

            def compute(self, data: None) -> None:  # pragma: no cover
                return None

        with self.assertRaises(InputError) as caught:
            Wrapper().run(None)
        self.assertEqual(caught.exception.stage, "inner")

    def test_unexpected_exceptions_are_not_swallowed_or_wrapped(self) -> None:
        with self.assertRaises(ZeroDivisionError):
            BuggyStage().run([])


class PipelineMechanicsTest(unittest.TestCase):
    def test_stages_run_in_order_and_feed_each_other(self) -> None:
        log: list[str] = []
        pipeline = (
            Pipeline.start(RecordingStage("a", log))
            .then(RecordingStage("b", log))
            .then(RecordingStage("c", log))
        )
        self.assertEqual(pipeline.run([]), ["a", "b", "c"])
        self.assertEqual(
            log,
            ["a.validate", "a.compute", "b.validate", "b.compute", "c.validate", "c.compute"],
        )

    def test_output_type_can_change_along_the_chain(self) -> None:
        pipeline = Pipeline.start(RecordingStage("a", [])).then(LengthStage())
        self.assertEqual(pipeline.run(["x"]), 2)

    def test_failure_stops_the_chain(self) -> None:
        log: list[str] = []
        pipeline = (
            Pipeline.start(RecordingStage("a", log))
            .then(RejectingStage(log))
            .then(RecordingStage("c", log))
        )
        with self.assertRaises(PipelineError) as caught:
            pipeline.run([])
        self.assertEqual(caught.exception.stage, "rejecting")
        self.assertEqual(log, ["a.validate", "a.compute", "rejecting.validate"])

    def test_then_returns_new_pipeline_and_keeps_original(self) -> None:
        base = Pipeline.start(RecordingStage("a", []))
        extended = base.then(RecordingStage("b", []))
        self.assertEqual(len(base.stages), 1)
        self.assertEqual(len(extended.stages), 2)
        self.assertEqual(base.run([]), ["a"])

    def test_pipeline_is_immutable(self) -> None:
        pipeline = Pipeline.start(RecordingStage("a", []))
        with self.assertRaises(FrozenInstanceError):
            pipeline.stages = ()  # type: ignore[misc]

    def test_empty_pipeline_is_rejected(self) -> None:
        with self.assertRaises(ValueError):
            Pipeline(())

    def test_default_pipeline_has_documented_stage_order(self) -> None:
        self.assertEqual(
            build_pipeline().stage_names, ("parse", "localize", "convert", "verify", "format")
        )

    def test_default_pipeline_is_reusable(self) -> None:
        pipeline = build_pipeline()
        first = pipeline.run(ConversionRequest("2026-07-15T14:00", "Europe/Berlin", "Asia/Tokyo"))
        second = pipeline.run(ConversionRequest("2026-07-15T14:00", "Europe/Berlin", "UTC"))
        self.assertEqual(first.iso, "2026-07-15T21:00:00+09:00")
        self.assertEqual(second.iso, "2026-07-15T12:00:00+00:00")


# --------------------------------------------------------------------------
# End-to-End: Pflichtfälle aus der Aufgabenstellung
# --------------------------------------------------------------------------


class RequiredScenariosEndToEndTest(unittest.TestCase):
    """Die vier geforderten Testfälle durch die vollständige Pipeline."""

    def setUp(self) -> None:
        self.pipeline = build_pipeline()

    # --- ungültige Zeitzone -----------------------------------------------

    def test_invalid_source_timezone(self) -> None:
        with self.assertRaises(InvalidTimezoneError) as caught:
            self.pipeline.run(ConversionRequest("2026-07-15T14:00", "Mars/Olympus_Mons", "UTC"))
        self.assertEqual(caught.exception.stage, "parse")
        self.assertEqual(caught.exception.field_name, "source_zone")

    def test_invalid_target_timezone(self) -> None:
        with self.assertRaises(InvalidTimezoneError) as caught:
            self.pipeline.run(ConversionRequest("2026-07-15T14:00", "UTC", "Europe/Atlantis"))
        self.assertEqual(caught.exception.field_name, "target_zone")

    # --- DST-/Sommerzeit-Übergang -----------------------------------------

    def test_spring_forward_gap_is_reported(self) -> None:
        with self.assertRaises(NonexistentLocalTimeError) as caught:
            self.pipeline.run(ConversionRequest("2026-03-29T02:30", "Europe/Berlin", "UTC"))
        self.assertEqual(caught.exception.stage, "localize")

    def test_spring_forward_gap_with_shift_policy(self) -> None:
        pipeline = build_pipeline(nonexistent=NonexistentTimePolicy.SHIFT_FORWARD)
        result = pipeline.run(ConversionRequest("2026-03-29T02:30", "Europe/Berlin", "UTC"))
        self.assertEqual(result.iso, "2026-03-29T01:30:00+00:00")
        self.assertEqual(result.conversion.resolution, LocalTimeResolution.GAP_SHIFTED_FORWARD)

    def test_fall_back_ambiguity_is_reported(self) -> None:
        with self.assertRaises(AmbiguousLocalTimeError):
            self.pipeline.run(ConversionRequest("2026-10-25T02:30", "Europe/Berlin", "UTC"))

    def test_fall_back_ambiguity_with_policies(self) -> None:
        request = ConversionRequest("2026-10-25T02:30", "Europe/Berlin", "UTC")
        earlier = build_pipeline(ambiguous=AmbiguousTimePolicy.EARLIER).run(request)
        later = build_pipeline(ambiguous=AmbiguousTimePolicy.LATER).run(request)
        self.assertEqual(earlier.iso, "2026-10-25T00:30:00+00:00")
        self.assertEqual(later.iso, "2026-10-25T01:30:00+00:00")

    def test_fall_back_ambiguity_resolved_by_offset(self) -> None:
        result = self.pipeline.run(
            ConversionRequest("2026-10-25T02:30+01:00", "Europe/Berlin", "Asia/Tokyo")
        )
        self.assertEqual(result.iso, "2026-10-25T10:30:00+09:00")

    def test_conversion_across_dst_between_zones_with_different_rules(self) -> None:
        # Zwischen US- (08.03.) und EU-Umstellung (29.03.) beträgt der Abstand
        # Berlin–New York nur 5 statt 6 Stunden.
        normal = self.pipeline.run(
            ConversionRequest("2026-03-02T12:00", "Europe/Berlin", "America/New_York")
        )
        shifted = self.pipeline.run(
            ConversionRequest("2026-03-16T12:00", "Europe/Berlin", "America/New_York")
        )
        self.assertEqual(normal.iso, "2026-03-02T06:00:00-05:00")
        self.assertEqual(shifted.iso, "2026-03-16T07:00:00-04:00")

    def test_target_lands_in_repeated_hour(self) -> None:
        result = self.pipeline.run(ConversionRequest("2026-10-25T01:30", "UTC", "Europe/Berlin"))
        self.assertEqual(result.iso, "2026-10-25T02:30:00+01:00")
        self.assertEqual(result.conversion.target.fold, 1)
        self.assertIn("CET", result.display)

    # --- Datumsüberlauf (Mitternacht) -------------------------------------

    def test_midnight_rollover_forward(self) -> None:
        result = self.pipeline.run(
            ConversionRequest("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo")
        )
        self.assertEqual(result.iso, "2027-01-01T07:30:00+09:00")
        self.assertEqual(result.conversion.day_shift, 1)
        self.assertIn("+1 Tag", result.display)

    def test_midnight_rollover_backward(self) -> None:
        result = self.pipeline.run(
            ConversionRequest("2026-01-01T00:30", "Europe/Berlin", "America/Los_Angeles")
        )
        self.assertEqual(result.iso, "2025-12-31T15:30:00-08:00")
        self.assertEqual(result.conversion.day_shift, -1)

    def test_rollover_across_date_line_by_two_days(self) -> None:
        result = self.pipeline.run(
            ConversionRequest("2026-06-01T00:30", "Pacific/Kiritimati", "Pacific/Pago_Pago")
        )
        self.assertEqual(result.iso, "2026-05-30T23:30:00-11:00")
        self.assertEqual(result.conversion.day_shift, -2)

    def test_rollover_into_leap_day(self) -> None:
        result = self.pipeline.run(ConversionRequest("2028-02-28T23:00", "UTC", "Asia/Tokyo"))
        self.assertEqual(result.conversion.target.date(), datetime(2028, 2, 29).date())

    def test_rollover_beyond_year_9999_is_reported(self) -> None:
        with self.assertRaises(DateOverflowError) as caught:
            self.pipeline.run(ConversionRequest("9999-12-31T23:00", "UTC", "Pacific/Kiritimati"))
        self.assertEqual(caught.exception.stage, "convert")

    # --- leere Eingabe ----------------------------------------------------

    def test_empty_timestamp(self) -> None:
        with self.assertRaises(EmptyInputError) as caught:
            self.pipeline.run(ConversionRequest("", "Europe/Berlin", "UTC"))
        self.assertEqual(caught.exception.field_name, "timestamp")
        self.assertEqual(caught.exception.stage, "parse")

    def test_blank_zone(self) -> None:
        with self.assertRaises(EmptyInputError) as caught:
            self.pipeline.run(ConversionRequest("2026-07-15T14:00", "   ", "UTC"))
        self.assertEqual(caught.exception.field_name, "source_zone")


class ErrorHierarchyTest(unittest.TestCase):
    def test_user_fixable_errors_are_input_errors(self) -> None:
        for error_type in (
            EmptyInputError,
            InvalidTimestampError,
            InvalidTimezoneError,
            NonexistentLocalTimeError,
            AmbiguousLocalTimeError,
        ):
            with self.subTest(error_type.__name__):
                self.assertTrue(issubclass(error_type, InputError))
                self.assertTrue(issubclass(error_type, PipelineError))

    def test_dst_errors_share_local_time_error(self) -> None:
        self.assertTrue(issubclass(NonexistentLocalTimeError, LocalTimeError))
        self.assertTrue(issubclass(AmbiguousLocalTimeError, LocalTimeError))


if __name__ == "__main__":
    unittest.main()
