"""Tests für Stufe 4 (verify): Gegenprüfung des Ergebnisses und Tageswechsel."""

import unittest
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

from tzpipeline import (
    ConvertedTime,
    DateOverflowError,
    LocalTimeResolution,
    ResultVerificationError,
    StageContractError,
)
from tzpipeline.stages import VerifyStage

BERLIN = ZoneInfo("Europe/Berlin")
TOKYO = ZoneInfo("Asia/Tokyo")
LOS_ANGELES = ZoneInfo("America/Los_Angeles")
KIRITIMATI = ZoneInfo("Pacific/Kiritimati")
PAGO_PAGO = ZoneInfo("Pacific/Pago_Pago")
UTC_ZONE = ZoneInfo("UTC")


def _converted(
    source: datetime, target: datetime, target_zone: ZoneInfo | None = None
) -> ConvertedTime:
    zone = target_zone if target_zone is not None else target.tzinfo
    assert isinstance(zone, ZoneInfo)
    return ConvertedTime(
        source=source, target=target, target_zone=zone, resolution=LocalTimeResolution.UNIQUE
    )


class AcceptedResultTest(unittest.TestCase):
    def test_consistent_conversion_passes_with_day_shift(self) -> None:
        cases = (
            ("gleicher Tag", datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN), TOKYO, 0),
            ("Folgetag", datetime(2026, 12, 31, 23, 30, tzinfo=BERLIN), TOKYO, 1),
            ("Vortag", datetime(2026, 1, 1, 0, 30, tzinfo=BERLIN), LOS_ANGELES, -1),
            ("zwei Tage zurück", datetime(2026, 6, 1, 0, 30, tzinfo=KIRITIMATI), PAGO_PAGO, -2),
            ("zwei Tage vor", datetime(2026, 5, 30, 23, 30, tzinfo=PAGO_PAGO), KIRITIMATI, 2),
        )
        for description, source, zone, expected_shift in cases:
            with self.subTest(description):
                result = VerifyStage().run(_converted(source, source.astimezone(zone)))
                self.assertEqual(result.day_shift, expected_shift)
                self.assertEqual(result.source, source)
                self.assertEqual(result.target, source.astimezone(zone))

    def test_second_occurrence_of_repeated_hour_is_accepted(self) -> None:
        source = datetime(2026, 10, 25, 1, 30, tzinfo=UTC_ZONE)
        target = source.astimezone(BERLIN)
        self.assertEqual(target.fold, 1)
        result = VerifyStage().run(_converted(source, target))
        self.assertEqual(result.target.fold, 1)

    def test_resolution_is_passed_through(self) -> None:
        source = datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)
        converted = ConvertedTime(
            source=source,
            target=source.astimezone(TOKYO),
            target_zone=TOKYO,
            resolution=LocalTimeResolution.GAP_SHIFTED_FORWARD,
        )
        self.assertEqual(
            VerifyStage().run(converted).resolution, LocalTimeResolution.GAP_SHIFTED_FORWARD
        )


class RejectedResultTest(unittest.TestCase):
    def test_target_in_wrong_zone_is_rejected(self) -> None:
        source = datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)
        converted = _converted(source, source.astimezone(TOKYO), target_zone=LOS_ANGELES)
        with self.assertRaises(ResultVerificationError) as caught:
            VerifyStage().run(converted)
        self.assertEqual(caught.exception.stage, "verify")
        self.assertIn("America/Los_Angeles", caught.exception.message)

    def test_changed_instant_is_rejected(self) -> None:
        source = datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)
        wrong = datetime(2026, 7, 15, 14, 0, tzinfo=TOKYO)  # gleiche Wanduhr, anderer Moment
        with self.assertRaises(ResultVerificationError) as caught:
            VerifyStage().run(_converted(source, wrong))
        self.assertIn("verschiedene Momente", caught.exception.message)

    def test_instant_check_ignores_same_zone_wall_clock_semantics(self) -> None:
        # Bei gleicher tzinfo vergleicht Python mit == nur Wanduhrzeiten und
        # ignoriert fold; die Prüfung muss die beiden 02:30 dennoch unterscheiden.
        first = datetime(2026, 10, 25, 2, 30, fold=0, tzinfo=BERLIN)
        second = datetime(2026, 10, 25, 2, 30, fold=1, tzinfo=BERLIN)
        self.assertEqual(first, second)  # Python-Semantik, die wir umgehen müssen
        with self.assertRaises(ResultVerificationError):
            VerifyStage().run(_converted(first, second))

    def test_nonexistent_target_wall_time_is_rejected(self) -> None:
        # 02:30 (fold=0, also UTC+1) am 29.03. existiert in Berlin nicht,
        # bezeichnet aber denselben Moment wie 01:30 UTC.
        source = datetime(2026, 3, 29, 1, 30, tzinfo=UTC_ZONE)
        impossible = datetime(2026, 3, 29, 2, 30, tzinfo=BERLIN)
        with self.assertRaises(ResultVerificationError) as caught:
            VerifyStage().run(_converted(source, impossible))
        self.assertIn("existiert", caught.exception.message)

    def test_non_canonical_fold_is_rejected(self) -> None:
        source = datetime(2026, 7, 15, 12, 0, tzinfo=UTC_ZONE)
        target = datetime(2026, 7, 15, 14, 0, fold=1, tzinfo=BERLIN)  # keine Doppelung im Juli
        with self.assertRaises(ResultVerificationError):
            VerifyStage().run(_converted(source, target))

    def test_unverifiable_target_near_year_one_raises_date_overflow(self) -> None:
        moment = datetime(1, 1, 1, 5, 0, tzinfo=TOKYO)  # UTC läge im Jahr 0
        with self.assertRaises(DateOverflowError):
            VerifyStage().run(_converted(moment, moment))


class VerifyContractTest(unittest.TestCase):
    def test_naive_or_fixed_offset_datetimes_violate_contract(self) -> None:
        aware = datetime(2026, 7, 15, 14, 0, tzinfo=BERLIN)
        naive = datetime(2026, 7, 15, 14, 0)
        fixed = datetime(2026, 7, 15, 14, 0, tzinfo=timezone(timedelta(hours=2)))
        for label, source, target in (
            ("naive Quelle", naive, aware),
            ("naives Ziel", aware, naive),
            ("festes Offset im Ziel", aware, fixed),
        ):
            with self.subTest(label):
                converted = ConvertedTime(
                    source=source,
                    target=target,
                    target_zone=BERLIN,
                    resolution=LocalTimeResolution.UNIQUE,
                )
                with self.assertRaises(StageContractError):
                    VerifyStage().run(converted)


if __name__ == "__main__":
    unittest.main()
