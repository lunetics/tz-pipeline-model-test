"""Stufe 5 — Format: deklarierte Schreibweise der Ausgabe und Abweisung einer namenlosen Zone."""

from __future__ import annotations

import unittest
from datetime import UTC, datetime
from pathlib import Path
from zoneinfo import TZPATH, ZoneInfo

from tzpipeline import Resolution, StageName, UnnamedZoneError
from tzpipeline.model import VerifiedConversion
from tzpipeline.stages import FormatStage


def _verified(source: datetime, target: datetime, day_shift: int = 0) -> VerifiedConversion:
    return VerifiedConversion(
        source=source, target=target, resolution=Resolution.LATER_OF_OVERLAP, day_shift=day_shift
    )


def _zone_file(key: str) -> Path | None:
    candidates = (Path(directory) / key for directory in TZPATH)
    return next((path for path in candidates if path.is_file()), None)


class NotationTest(unittest.TestCase):
    def test_readings_carry_offset_and_zone_name_and_instant_ends_with_z(self) -> None:
        source = datetime(2026, 10, 25, 1, 30, tzinfo=UTC).astimezone(ZoneInfo("Europe/Berlin"))
        target = source.astimezone(ZoneInfo("America/New_York"))
        result = FormatStage().run(_verified(source, target, day_shift=-1))
        self.assertEqual(result.source, "2026-10-25T02:30:00+01:00[Europe/Berlin]")
        self.assertEqual(result.target, "2026-10-24T21:30:00-04:00[America/New_York]")
        self.assertEqual(result.instant_utc, "2026-10-25T01:30:00Z")
        self.assertIs(result.resolution, Resolution.LATER_OF_OVERLAP)
        self.assertEqual(result.day_shift, -1)

    def test_fraction_of_a_second_is_kept(self) -> None:
        source = datetime(2026, 7, 14, 9, 30, 15, 250_000, tzinfo=ZoneInfo("Asia/Kolkata"))
        target = source.astimezone(ZoneInfo("Asia/Kathmandu"))
        result = FormatStage().run(_verified(source, target))
        self.assertEqual(result.target, "2026-07-14T09:45:15.250000+05:45[Asia/Kathmandu]")
        self.assertEqual(result.instant_utc, "2026-07-14T04:00:15.250000Z")

    def test_utc_target_also_names_its_zone(self) -> None:
        source = datetime(2026, 1, 15, 10, 0, tzinfo=ZoneInfo("Europe/Berlin"))
        result = FormatStage().run(_verified(source, source.astimezone(ZoneInfo("UTC"))))
        self.assertEqual(result.target, "2026-01-15T09:00:00+00:00[UTC]")
        self.assertEqual(result.instant_utc, "2026-01-15T09:00:00Z")


class UnnamedZoneTest(unittest.TestCase):
    def test_zone_without_iana_name_cannot_be_written(self) -> None:
        path = _zone_file("Europe/Berlin")
        if path is None:
            self.skipTest("keine Zonendatei unter TZPATH")
        with path.open("rb") as handle:
            unnamed = ZoneInfo.from_file(handle)
        source = datetime(2026, 7, 14, 9, 30, tzinfo=ZoneInfo("Europe/Berlin"))
        for verified in (
            _verified(source, source.astimezone(unnamed)),
            _verified(source.astimezone(unnamed), source),
        ):
            with self.subTest(verified=verified), self.assertRaises(UnnamedZoneError) as caught:
                FormatStage().run(verified)
            self.assertIs(caught.exception.stage, StageName.FORMAT)


if __name__ == "__main__":
    unittest.main()
