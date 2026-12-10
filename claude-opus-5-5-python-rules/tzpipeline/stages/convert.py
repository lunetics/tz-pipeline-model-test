"""Stage 3 — reshape into the target zone: the same instant, read in zone B."""

from __future__ import annotations

from tzpipeline.chain import Stage
from tzpipeline.errors import DateRangeError, StageName
from tzpipeline.model import ConvertedTime, LocalizedTime, is_convertible


class ConvertStage(Stage[LocalizedTime, ConvertedTime]):
    """Computes only on the time axis (`astimezone`), never with `timedelta` on the wall-clock time."""

    name = StageName.CONVERT

    def validate(self, value: LocalizedTime) -> None:
        # Source value first, else the computation of `instant` would already overflow.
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
