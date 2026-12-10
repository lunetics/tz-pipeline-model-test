"""Stufe 4 — Verify: falsches Ergebnis abgewiesen, richtiges bekommt seinen Tagesversatz."""

from __future__ import annotations

import unittest
from datetime import UTC, datetime
from zoneinfo import ZoneInfo

from tzpipeline import Resolution, ResultCheck, ResultCheckError, StageName
from tzpipeline.model import ConvertedTime
from tzpipeline.stages import VerifyStage

BERLIN = ZoneInfo("Europe/Berlin")
NEW_YORK = ZoneInfo("America/New_York")


def _converted(source: datetime, target: datetime, target_zone: ZoneInfo) -> ConvertedTime:
    return ConvertedTime(
        source=source, target=target, target_zone=target_zone, resolution=Resolution.UNIQUE
    )


class RejectsWrongResultTest(unittest.TestCase):
    def test_result_in_another_zone_than_requested(self) -> None:
        source = datetime(2026, 7, 14, 9, 30, tzinfo=BERLIN)
        wrong_zone = source.astimezone(ZoneInfo("America/Chicago"))
        with self.assertRaises(ResultCheckError) as caught:
            VerifyStage().run(_converted(source, wrong_zone, NEW_YORK))
        self.assertIs(caught.exception.check, ResultCheck.TARGET_ZONE)
        self.assertEqual(caught.exception.expected, "America/New_York")
        self.assertEqual(caught.exception.actual, "America/Chicago")
        self.assertIs(caught.exception.stage, StageName.VERIFY)

    def test_result_that_is_a_different_instant(self) -> None:
        source = datetime(2026, 7, 14, 9, 30, tzinfo=BERLIN)
        # Typischer Fehler: wall-clock time übernommen statt umgerechnet.
        same_wall_clock = source.replace(tzinfo=NEW_YORK)
        with self.assertRaises(ResultCheckError) as caught:
            VerifyStage().run(_converted(source, same_wall_clock, NEW_YORK))
        self.assertIs(caught.exception.check, ResultCheck.SAME_INSTANT)
        self.assertEqual(caught.exception.expected, "2026-07-14T07:30:00+00:00")
        self.assertEqual(caught.exception.actual, "2026-07-14T13:30:00+00:00")

    def test_result_reading_inside_a_dst_gap(self) -> None:
        # 02:30 am 08.03.2026 gibt es in New York nicht; fold=0 deutet es als 07:30Z.
        gap_reading = datetime(2026, 3, 8, 2, 30, tzinfo=NEW_YORK)
        source = gap_reading.astimezone(UTC).astimezone(BERLIN)
        with self.assertRaises(ResultCheckError) as caught:
            VerifyStage().run(_converted(source, gap_reading, NEW_YORK))
        self.assertIs(caught.exception.check, ResultCheck.NORMALIZED_READING)
        self.assertEqual(caught.exception.expected, "2026-03-08T03:30:00-04:00")


class DayShiftTest(unittest.TestCase):
    def test_day_shift_counts_calendar_dates_of_both_zones(self) -> None:
        cases = (
            (datetime(2026, 7, 14, 9, 30, tzinfo=BERLIN), "America/New_York", 0),
            (datetime(2026, 12, 31, 23, 30, tzinfo=BERLIN), "Asia/Tokyo", 1),
            (datetime(2026, 1, 1, 0, 30, tzinfo=BERLIN), "America/Los_Angeles", -1),
            (
                datetime(2026, 6, 15, 23, 30, tzinfo=ZoneInfo("Pacific/Pago_Pago")),
                "Pacific/Kiritimati",
                2,
            ),
            (
                datetime(2026, 6, 17, 0, 30, tzinfo=ZoneInfo("Pacific/Kiritimati")),
                "Pacific/Pago_Pago",
                -2,
            ),
        )
        for source, target_key, expected in cases:
            target_zone = ZoneInfo(target_key)
            target = source.astimezone(target_zone)
            with self.subTest(source=source, target=target_key):
                verified = VerifyStage().run(_converted(source, target, target_zone))
                self.assertEqual(verified.day_shift, expected)
                self.assertEqual(verified.target, target)
                self.assertIs(verified.resolution, Resolution.UNIQUE)

    def test_same_instant_with_another_zone_object_of_the_same_name_passes(self) -> None:
        source = datetime(2026, 7, 14, 9, 30, tzinfo=BERLIN)
        uncached = ZoneInfo.no_cache("America/New_York")
        verified = VerifyStage().run(_converted(source, source.astimezone(uncached), NEW_YORK))
        self.assertEqual(verified.day_shift, 0)


if __name__ == "__main__":
    unittest.main()
