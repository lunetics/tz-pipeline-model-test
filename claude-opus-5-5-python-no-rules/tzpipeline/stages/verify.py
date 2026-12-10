"""Stage 4: independently cross-check the conversion result."""

from typing import ClassVar

from tzpipeline.errors import DateOverflowError, ResultVerificationError, StageContractError
from tzpipeline.models import ConvertedTime, VerifiedConversion
from tzpipeline.stage import Stage
from tzpipeline.timemath import (
    format_utc_offset,
    round_trips,
    utc_epoch_microseconds,
    utc_offset_of,
    zone_of,
)


class VerifyStage(Stage[ConvertedTime, VerifiedConversion]):
    """Checks the result of the conversion and determines the day shift.

    Checked – regardless of how the previous stage computed:

    1. The target lies in the requested zone.
    2. Source and target denote the same instant (overflow-safe comparison
       via microseconds since the epoch instead of ``==``, which with the
       same tzinfo only compares wall times).
    3. The target wall time exists in the target zone and carries the
       canonical ``fold`` (no gap, no wrong side of a repeated hour).

    The day shift (``day_shift``) is then determined. For the same instant
    it necessarily lies in ``[-2, +2]``: datetime limits offsets to less than
    ±24 h, so two wall times of the same instant are less than 48 h apart
    (per IANA in reality: UTC+14 to UTC−12).
    """

    name: ClassVar[str] = "verify"

    def validate(self, data: ConvertedTime) -> None:
        for label, moment in (("source", data.source), ("target", data.target)):
            if zone_of(moment) is None:
                raise StageContractError(
                    f"ConvertedTime.{label} muss eine ZoneInfo als tzinfo tragen."
                )

    def compute(self, data: ConvertedTime) -> VerifiedConversion:
        actual_zone = zone_of(data.target)
        if actual_zone is None or actual_zone.key != data.target_zone.key:
            raise ResultVerificationError(
                f"Ergebnis liegt in {data.target.tzinfo}, angefordert war {data.target_zone.key}."
            )

        if utc_epoch_microseconds(data.source) != utc_epoch_microseconds(data.target):
            raise ResultVerificationError(
                f"Zeitpunkt verändert: Quelle {data.source.isoformat()} und "
                f"Ziel {data.target.isoformat()} bezeichnen verschiedene Momente."
            )

        try:
            canonical = round_trips(data.target)
        except OverflowError as error:
            raise DateOverflowError(
                f"Ergebnis {data.target.isoformat(sep=' ')} lässt sich nicht gegenprüfen"
            ) from error
        if not canonical:
            raise ResultVerificationError(
                f"Ziel-Ortszeit {data.target.replace(tzinfo=None).isoformat(sep=' ')} "
                f"(fold={data.target.fold}, UTC{format_utc_offset(utc_offset_of(data.target))}) "
                f"existiert in {data.target_zone.key} so nicht."
            )

        return VerifiedConversion(
            source=data.source,
            target=data.target,
            resolution=data.resolution,
            day_shift=(data.target.date() - data.source.date()).days,
        )
