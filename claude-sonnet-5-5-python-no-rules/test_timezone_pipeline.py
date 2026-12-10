import unittest
from datetime import datetime, timedelta, timezone

from timezone_pipeline import (
    ConversionError, ConvertZone, EmptyInputError, InvalidTimestampError,
    InvalidTimezoneError, NonexistentLocalTimeError, Pipeline, RawRequest,
    Render, ResultValidationError, ValidateInput, VerifyResult, Conversion,
    ValidRequest, load_zone,
)


def run(ts, src, dst):
    return Pipeline().run(RawRequest(ts, src, dst))


class InvalidZone(unittest.TestCase):
    def test_unknown(self):
        with self.assertRaises(InvalidTimezoneError):
            run("2024-01-01T00:00:00", "Mars/Olympus", "UTC")

    def test_unknown_target(self):
        with self.assertRaises(InvalidTimezoneError):
            run("2024-01-01T00:00:00", "UTC", "Nope")

    def test_empty_and_path_traversal(self):
        for name in ("", "  ", "../etc/passwd"):
            with self.assertRaises(InvalidTimezoneError):
                load_zone(name)


class Dst(unittest.TestCase):
    def test_offset_changes_across_transition(self):
        before = run("2024-03-31T01:30:00", "Europe/Berlin", "UTC")
        after = run("2024-03-31T03:30:00", "Europe/Berlin", "UTC")
        self.assertIn("2024-03-31T00:30:00+00:00", before.text)
        self.assertIn("2024-03-31T01:30:00+00:00", after.text)

    def test_gap_rejected(self):
        with self.assertRaises(NonexistentLocalTimeError):
            run("2024-03-31T02:30:00", "Europe/Berlin", "UTC")

    def test_ambiguous_uses_first_occurrence(self):
        out = run("2024-10-27T02:30:00", "Europe/Berlin", "UTC")
        self.assertIn("2024-10-27T00:30:00+00:00", out.text)  # CEST

    def test_summer_vs_winter_offset(self):
        self.assertIn("06:00:00-04:00", run("2024-06-15T12:00:00", "Europe/Berlin", "America/New_York").text)
        self.assertIn("06:00:00-05:00", run("2024-01-15T12:00:00", "Europe/Berlin", "America/New_York").text)


class MidnightOverflow(unittest.TestCase):
    def test_next_day_and_year(self):
        out = run("2024-12-31T23:30:00", "America/New_York", "Asia/Tokyo")
        self.assertIn("2025-01-01T13:30:00+09:00", out.text)
        self.assertEqual(out.day_shift, 1)

    def test_previous_day(self):
        out = run("2024-03-01T00:30:00", "Asia/Tokyo", "America/New_York")
        self.assertEqual(out.day_shift, -1)

    def test_leap_day(self):
        out = run("2024-02-28T23:00:00", "UTC", "Europe/Berlin")
        self.assertIn("2024-02-29T00:00:00+01:00", out.text)

    def test_datetime_max_overflow(self):
        with self.assertRaises(ConversionError):
            run("9999-12-31T23:00:00", "UTC", "Asia/Tokyo")


class EmptyOrBadInput(unittest.TestCase):
    def test_empty(self):
        for ts in ("", "   "):
            with self.assertRaises(EmptyInputError):
                run(ts, "UTC", "UTC")

    def test_garbage(self):
        with self.assertRaises(InvalidTimestampError):
            run("gestern", "UTC", "UTC")

    def test_offset_rejected(self):
        with self.assertRaises(InvalidTimestampError):
            run("2024-01-01T00:00:00+02:00", "UTC", "UTC")


class Stages(unittest.TestCase):
    def test_validate_returns_aware(self):
        v = ValidateInput().run(RawRequest("2024-01-01T10:00", "UTC", "Asia/Tokyo"))
        self.assertIsNotNone(v.source_time.tzinfo)

    def test_convert_rejects_naive(self):
        with self.assertRaises(ConversionError):
            ConvertZone().run(ValidRequest(datetime(2024, 1, 1), load_zone("UTC")))

    def test_verify_detects_wrong_result(self):
        src = datetime(2024, 1, 1, 12, tzinfo=timezone.utc)
        bad = (src + timedelta(hours=1)).astimezone(load_zone("Asia/Tokyo"))
        with self.assertRaises(ResultValidationError):
            VerifyResult().run(Conversion(src, bad))

    def test_render_rejects_implausible_shift(self):
        from timezone_pipeline import VerifiedConversion
        src = datetime(2024, 1, 1, tzinfo=timezone.utc)
        with self.assertRaises(ResultValidationError):
            Render().run(VerifiedConversion(Conversion(src, src), 5))


if __name__ == "__main__":
    unittest.main()
