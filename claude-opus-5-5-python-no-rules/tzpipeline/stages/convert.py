"""Stufe 3: Zeitpunkt aus der Quellzone in die Zielzone umformen."""

from typing import ClassVar

from tzpipeline.errors import DateOverflowError, StageContractError
from tzpipeline.models import ConvertedTime, LocalizedTime
from tzpipeline.stage import Stage
from tzpipeline.timemath import is_aware, zone_of


class ConvertStage(Stage[LocalizedTime, ConvertedTime]):
    """Rechnet den Zeitpunkt in die Zielzone um; der Zeitpunkt selbst bleibt gleich.

    Überschreitet die Wanduhrzeit der Zielzone den datetime-Bereich
    (z. B. 9999-12-31 23:00 UTC nach Pacific/Kiritimati, UTC+14), wird
    :class:`DateOverflowError` ausgelöst statt eines nackten ``OverflowError``.
    """

    name: ClassVar[str] = "convert"

    def validate(self, data: LocalizedTime) -> None:
        if not is_aware(data.moment):
            raise StageContractError("LocalizedTime.moment muss zonenbehaftet sein.")
        if zone_of(data.moment) is None:
            raise StageContractError(
                "LocalizedTime.moment muss eine ZoneInfo als tzinfo tragen, "
                f"nicht {type(data.moment.tzinfo).__name__}."
            )

    def compute(self, data: LocalizedTime) -> ConvertedTime:
        try:
            target = data.moment.astimezone(data.target_zone)
        except OverflowError as error:
            raise DateOverflowError(
                f"{data.moment.isoformat(sep=' ')} ergibt in {data.target_zone.key} "
                f"ein Datum außerhalb des darstellbaren Bereichs"
            ) from error
        return ConvertedTime(
            source=data.moment,
            target=target,
            target_zone=data.target_zone,
            resolution=data.resolution,
        )
