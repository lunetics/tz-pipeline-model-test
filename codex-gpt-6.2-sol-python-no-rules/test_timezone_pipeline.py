import unittest
from datetime import UTC, datetime
from zoneinfo import ZoneInfo

from timezone_pipeline import (
    AmbiguousTimeError,
    ConversionError,
    ConvertedTime,
    InputError,
    InvalidZoneError,
    NonexistentTimeError,
    OutputError,
    ResolvedInput,
    VerificationError,
    convert_timestamp,
    convert_to_target,
    format_output,
    verify_result,
)


class TimestampPipelineTests(unittest.TestCase):
    def test_invalid_source_or_target_zone(self) -> None:
        cases = (
            ("Invalid/Zone", "UTC", "Quellzone"),
            ("UTC", "Invalid/Zone", "Zielzone"),
            ("UTC", "../Berlin", "Zielzone"),
            ("UTC", " ", "Zielzone"),
        )
        for source, target, role in cases:
            with self.subTest(source=source, target=target):
                with self.assertRaisesRegex(InvalidZoneError, role):
                    convert_timestamp("2024-01-01T12:00:00", source, target)

    def test_empty_timestamp(self) -> None:
        for timestamp in ("", " \t"):
            with self.subTest(timestamp=timestamp):
                with self.assertRaises(InputError):
                    convert_timestamp(timestamp, "UTC", "Europe/Berlin")

    def test_invalid_timestamp_format_or_date(self) -> None:
        for timestamp in (
            "2024-02-30T12:00:00",
            "2024-01-01",
            "2024-01-01T12:00:00+01:00",
            "2024-01-01T12:00:00.1234567",
        ):
            with self.subTest(timestamp=timestamp):
                with self.assertRaises(InputError):
                    convert_timestamp(timestamp, "UTC", "Europe/Berlin")

    def test_conversion_crosses_midnight_and_new_year(self) -> None:
        self.assertEqual(
            convert_timestamp("2024-12-31T23:30:00", "America/New_York", "Europe/Berlin"),
            "2025-01-01T05:30:00+01:00 [Europe/Berlin]",
        )

    def test_conversion_crosses_spring_transition(self) -> None:
        self.assertEqual(
            convert_timestamp("2024-03-31T00:59:59", "UTC", "Europe/Berlin"),
            "2024-03-31T01:59:59+01:00 [Europe/Berlin]",
        )
        self.assertEqual(
            convert_timestamp("2024-03-31T01:00:00", "UTC", "Europe/Berlin"),
            "2024-03-31T03:00:00+02:00 [Europe/Berlin]",
        )

    def test_skipped_source_time_is_rejected(self) -> None:
        with self.assertRaises(NonexistentTimeError):
            convert_timestamp("2024-03-31T02:30:00", "Europe/Berlin", "UTC")

    def test_repeated_source_time_is_rejected(self) -> None:
        with self.assertRaises(AmbiguousTimeError):
            convert_timestamp("2024-10-27T02:30:00", "Europe/Berlin", "UTC")

    def test_repeated_target_times_keep_distinct_offsets(self) -> None:
        self.assertEqual(
            convert_timestamp("2024-10-27T00:30:00", "UTC", "Europe/Berlin"),
            "2024-10-27T02:30:00+02:00 [Europe/Berlin]",
        )
        self.assertEqual(
            convert_timestamp("2024-10-27T01:30:00", "UTC", "Europe/Berlin"),
            "2024-10-27T02:30:00+01:00 [Europe/Berlin]",
        )

    def test_fractional_seconds_with_same_source_and_target(self) -> None:
        self.assertEqual(
            convert_timestamp("2024-01-01T12:00:00.123456", "Europe/Berlin", "Europe/Berlin"),
            "2024-01-01T12:00:00.123456+01:00 [Europe/Berlin]",
        )

    def test_out_of_range_target_time_has_a_typed_error(self) -> None:
        with self.assertRaises(ConversionError):
            convert_timestamp("9999-12-31T23:59:59", "UTC", "Europe/Berlin")


class StepValidationTests(unittest.TestCase):
    def test_conversion_rejects_an_instant_without_timezone(self) -> None:
        with self.assertRaises(ConversionError):
            convert_to_target(ResolvedInput(datetime(2024, 1, 1), ZoneInfo("UTC")))

    def test_verification_rejects_wrong_zone_even_for_same_instant(self) -> None:
        instant = datetime(2024, 1, 1, tzinfo=UTC)
        converted = ConvertedTime(instant, ZoneInfo("Europe/Berlin"), instant)
        with self.assertRaisesRegex(VerificationError, "falsche Zeitzone"):
            verify_result(converted)

    def test_verification_rejects_the_wrong_occurrence_of_repeated_time(self) -> None:
        berlin = ZoneInfo("Europe/Berlin")
        instant = datetime(2024, 10, 27, 0, 30, tzinfo=UTC)
        wrong_occurrence = instant.astimezone(berlin).replace(fold=1)
        with self.assertRaisesRegex(VerificationError, "anderen Zeitpunkt"):
            verify_result(ConvertedTime(instant, berlin, wrong_occurrence))

    def test_verification_rejects_a_skipped_time_even_if_the_utc_instant_matches(self) -> None:
        berlin = ZoneInfo("Europe/Berlin")
        skipped_time = datetime(2024, 3, 31, 2, 30, tzinfo=berlin)
        with self.assertRaisesRegex(VerificationError, "Zielzone ungültig"):
            verify_result(ConvertedTime(skipped_time.astimezone(UTC), berlin, skipped_time))

    def test_output_rejects_a_timestamp_without_a_named_zone(self) -> None:
        with self.assertRaises(OutputError):
            format_output(datetime(2024, 1, 1, tzinfo=UTC))
