"""Tests für Stufe 5 (format): ISO-Ausgabe, Anzeige, Tageswechsel und Hinweise."""

import unittest
from datetime import datetime
from zoneinfo import ZoneInfo

from tzpipeline import LocalTimeResolution, StageContractError, VerifiedConversion
from tzpipeline.stages import FormatStage
from tzpipeline.stages.format import describe_day_shift

BERLIN = ZoneInfo("Europe/Berlin")
TOKYO = ZoneInfo("Asia/Tokyo")
KOLKATA = ZoneInfo("Asia/Kolkata")
UTC_ZONE = ZoneInfo("UTC")


def _verified(
    source: datetime,
    target_zone: ZoneInfo,
    resolution: LocalTimeResolution = LocalTimeResolution.UNIQUE,
) -> VerifiedConversion:
    target = source.astimezone(target_zone)
    return VerifiedConversion(
        source=source,
        target=target,
        resolution=resolution,
        day_shift=(target.date() - source.date()).days,
    )


class FormatOutputTest(unittest.TestCase):
    def test_iso_contains_offset(self) -> None:
        result = FormatStage().run(_verified(datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN), TOKYO))
        self.assertEqual(result.iso, "2026-07-15T21:00:00+09:00")

    def test_display_names_zone_abbreviation_offset_and_key(self) -> None:
        result = FormatStage().run(_verified(datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN), TOKYO))
        self.assertEqual(result.display, "2026-07-15 21:00:00 JST (UTC+09:00) [Asia/Tokyo]")
        self.assertEqual(str(result), result.display)

    def test_display_marks_day_shift(self) -> None:
        result = FormatStage().run(_verified(datetime(2026, 12, 31, 23, 30, tzinfo=BERLIN), TOKYO))
        self.assertEqual(result.display, "2027-01-01 07:30:00 JST (UTC+09:00) [Asia/Tokyo], +1 Tag")

    def test_display_handles_half_hour_offsets(self) -> None:
        result = FormatStage().run(
            _verified(datetime(2026, 7, 15, 12, 0, tzinfo=UTC_ZONE), KOLKATA)
        )
        self.assertIn("(UTC+05:30)", result.display)

    def test_display_mentions_non_unique_resolution(self) -> None:
        source = datetime(2026, 10, 25, 2, 30, fold=1, tzinfo=BERLIN)
        result = FormatStage().run(_verified(source, UTC_ZONE, LocalTimeResolution.AMBIGUOUS_LATER))
        self.assertIn("Hinweis", result.display)
        self.assertIn(LocalTimeResolution.AMBIGUOUS_LATER.value, result.display)

    def test_unique_resolution_has_no_hint(self) -> None:
        result = FormatStage().run(_verified(datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN), TOKYO))
        self.assertNotIn("Hinweis", result.display)

    def test_keeps_reference_to_verified_conversion(self) -> None:
        verified = _verified(datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN), TOKYO)
        self.assertIs(FormatStage().run(verified).conversion, verified)


class DescribeDayShiftTest(unittest.TestCase):
    def test_wording(self) -> None:
        for shift, text in (
            (0, "gleicher Tag"),
            (1, "+1 Tag"),
            (-1, "-1 Tag"),
            (2, "+2 Tage"),
            (-2, "-2 Tage"),
        ):
            with self.subTest(shift=shift):
                self.assertEqual(describe_day_shift(shift), text)


class FormatContractTest(unittest.TestCase):
    def test_inconsistent_day_shift_violates_contract(self) -> None:
        source = datetime(2026, 12, 31, 23, 30, tzinfo=BERLIN)
        verified = VerifiedConversion(
            source=source,
            target=source.astimezone(TOKYO),
            resolution=LocalTimeResolution.UNIQUE,
            day_shift=0,  # richtig wäre +1
        )
        with self.assertRaises(StageContractError) as caught:
            FormatStage().run(verified)
        self.assertEqual(caught.exception.stage, "format")

    def test_source_without_zoneinfo_violates_contract(self) -> None:
        target = datetime(2026, 7, 15, 21, 0, tzinfo=TOKYO)
        verified = VerifiedConversion(
            source=datetime(2026, 7, 15, 14, 0),
            target=target,
            resolution=LocalTimeResolution.UNIQUE,
            day_shift=0,
        )
        with self.assertRaises(StageContractError):
            FormatStage().run(verified)

    def test_target_without_zoneinfo_violates_contract(self) -> None:
        source = datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)
        verified = VerifiedConversion(
            source=source,
            target=datetime(2026, 7, 15, 21, 0),
            resolution=LocalTimeResolution.UNIQUE,
            day_shift=0,
        )
        with self.assertRaises(StageContractError):
            FormatStage().run(verified)


if __name__ == "__main__":
    unittest.main()
