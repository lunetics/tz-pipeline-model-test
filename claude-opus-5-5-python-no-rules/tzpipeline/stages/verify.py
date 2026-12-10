"""Stufe 4: Umrechnungsergebnis unabhängig gegenprüfen."""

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
    """Prüft das Ergebnis der Umrechnung und ermittelt den Tageswechsel.

    Geprüft wird – unabhängig davon, wie die Vorstufe gerechnet hat:

    1. Das Ziel liegt in der angeforderten Zone.
    2. Quelle und Ziel bezeichnen denselben Zeitpunkt (überlaufsicherer
       Vergleich über Mikrosekunden seit Epoche statt ``==``, das bei
       gleicher tzinfo nur Wanduhrzeiten vergleicht).
    3. Die Ziel-Wanduhrzeit existiert in der Zielzone und trägt das
       kanonische ``fold`` (keine Lücke, keine falsche Doppelungsseite).

    Danach wird der Tageswechsel (``day_shift``) ermittelt. Er liegt bei
    gleichem Zeitpunkt zwangsläufig in ``[-2, +2]``: datetime begrenzt
    Offsets auf weniger als ±24 h, zwei Wanduhrzeiten desselben Moments
    trennen also weniger als 48 h (real nach IANA: UTC+14 bis UTC−12).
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
