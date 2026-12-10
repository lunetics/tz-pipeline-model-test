"""Stufe 3 — in die Zielzone umformen: derselbe instant, gelesen in Zone B."""

from __future__ import annotations

from tzpipeline.chain import Stage
from tzpipeline.errors import DateRangeError, StageName
from tzpipeline.model import ConvertedTime, LocalizedTime, is_convertible


class ConvertStage(Stage[LocalizedTime, ConvertedTime]):
    """Rechnet nur auf der Zeitachse (`astimezone`), nie mit `timedelta` auf der wall-clock time."""

    name = StageName.CONVERT

    def validate(self, value: LocalizedTime) -> None:
        # Erst der Quellwert, sonst liefe schon die Berechnung von `instant` über.
        if not is_convertible(value.source.date()):
            raise DateRangeError(value.source.isoformat(), stage=self.name)
        if not is_convertible(value.instant.date()):
            raise DateRangeError(value.instant.isoformat(), stage=self.name)

    def _compute(self, value: LocalizedTime) -> ConvertedTime:
        return ConvertedTime(
            source=value.source,
            target=value.instant.astimezone(value.target_zone),
            target_zone=value.target_zone,
            resolution=value.resolution,
        )
