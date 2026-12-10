import unittest
from datetime import datetime
from zoneinfo import ZoneInfo

from timezone_pipeline import (
    CheckResult, CheckedTime, ConversionError, ConvertedTime, ConvertZone,
    FormatOutput, InputError, LocalTimeError, Request, TimeZoneError,
    ValidatedInput, convert,
)


class PipelineTests(unittest.TestCase):
    def test_unknown_zone(self) -> None:
        with self.assertRaises(TimeZoneError):
            convert(Request("2024-01-01T12:00", "Europe/Nowhere", "UTC"))
        with self.assertRaises(TimeZoneError):
            convert(Request("2024-01-01T12:00", "UTC", "../bad"))

    def test_empty_input(self) -> None:
        for timestamp in ("", "   "):
            with self.subTest(timestamp=timestamp), self.assertRaises(InputError):
                convert(Request(timestamp, "UTC", "UTC"))

    def test_spring_transition(self) -> None:
        self.assertEqual(convert(Request("2024-03-31T01:30", "UTC", "Europe/Berlin")),
                         "2024-03-31T03:30:00+02:00 [Europe/Berlin]")
        with self.assertRaises(LocalTimeError):
            convert(Request("2024-03-31T02:30", "Europe/Berlin", "UTC"))

    def test_autumn_ambiguous_time(self) -> None:
        with self.assertRaises(LocalTimeError):
            convert(Request("2024-10-27T02:30", "Europe/Berlin", "UTC"))
        self.assertEqual(convert(Request("2024-10-27T01:30", "UTC", "Europe/Berlin")),
                         "2024-10-27T02:30:00+01:00 [Europe/Berlin]")

    def test_date_rollover(self) -> None:
        self.assertEqual(convert(Request("2024-01-01T23:30", "UTC", "Asia/Tokyo")),
                         "2024-01-02T08:30:00+09:00 [Asia/Tokyo]")

    def test_invalid_timestamp(self) -> None:
        for timestamp in ("nope", "2024-01-01", "2024-01-01T12:00+01:00"):
            with self.subTest(timestamp=timestamp), self.assertRaises(InputError):
                convert(Request(timestamp, "UTC", "UTC"))

    def test_stages_validate_inputs(self) -> None:
        utc = ZoneInfo("UTC")
        naive = datetime(2024, 1, 1)
        with self.assertRaises(ConversionError):
            ConvertZone().run(ValidatedInput(naive, utc))
        with self.assertRaises(ConversionError):
            CheckResult().run(ConvertedTime(naive.replace(tzinfo=utc), datetime(2024, 1, 2, tzinfo=utc), utc))
        with self.assertRaises(ConversionError):
            FormatOutput().run(CheckedTime(naive, utc))

    def test_range_overflow_is_visible(self) -> None:
        with self.assertRaises((InputError, ConversionError)):
            convert(Request("9999-12-31T23:59", "UTC", "Asia/Tokyo"))


if __name__ == "__main__":
    unittest.main()
