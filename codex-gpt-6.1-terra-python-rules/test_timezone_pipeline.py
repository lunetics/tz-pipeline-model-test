import unittest
from datetime import datetime, timezone
from zoneinfo import ZoneInfo

from timezone_pipeline import (
    ConversionError, ConvertTime, ConvertedTime, FormatOutput, InputError,
    Request, ValidatedInput, VerificationError, VerifyResult, convert,
)


class PipelineTests(unittest.TestCase):
    def test_invalid_zone(self) -> None:
        with self.assertRaises(InputError):
            convert(Request("2024-01-01T12:00", "Invalid/Zone", "UTC"))
        with self.assertRaises(InputError):
            convert(Request("2024-01-01T12:00", "UTC", "Invalid/Zone"))

    def test_empty_input(self) -> None:
        with self.assertRaises(InputError):
            convert(Request("", "UTC", "Europe/Berlin"))

    def test_spring_transition(self) -> None:
        self.assertEqual(convert(Request("2024-03-31T01:30", "Europe/Berlin", "UTC")),
                         "2024-03-31T00:30:00+00:00 [UTC]")
        self.assertEqual(convert(Request("2024-03-31T03:30", "Europe/Berlin", "UTC")),
                         "2024-03-31T01:30:00+00:00 [UTC]")
        with self.assertRaisesRegex(InputError, "existiert"):
            convert(Request("2024-03-31T02:30", "Europe/Berlin", "UTC"))

    def test_fall_overlap_rejected(self) -> None:
        with self.assertRaisesRegex(InputError, "mehrdeutig"):
            convert(Request("2024-10-27T02:30", "Europe/Berlin", "UTC"))

    def test_midnight_rollover(self) -> None:
        self.assertEqual(convert(Request("2024-01-01T00:30", "UTC", "America/New_York")),
                         "2023-12-31T19:30:00-05:00 [America/New_York]")

    def test_rejects_offset_and_date_only(self) -> None:
        for timestamp in ("2024-01-01T12:00+01:00", "2024-01-01"):
            with self.subTest(timestamp=timestamp), self.assertRaises(InputError):
                convert(Request(timestamp, "UTC", "UTC"))

    def test_stages_reject_invalid_inputs(self) -> None:
        with self.assertRaises(ConversionError):
            ConvertTime().apply(ValidatedInput(datetime(2024, 1, 1), ZoneInfo("UTC")))
        with self.assertRaises(VerificationError):
            VerifyResult().apply(ConvertedTime(datetime(2024, 1, 1, tzinfo=timezone.utc),
                                               datetime(2024, 1, 2, tzinfo=timezone.utc), ZoneInfo("UTC")))
        with self.assertRaises(VerificationError):
            FormatOutput().apply(None)  # type: ignore[arg-type]


if __name__ == "__main__":
    unittest.main()
