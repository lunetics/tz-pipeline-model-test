"""Stage 4 — check the result: only a result matching the requirement reaches the output."""

from __future__ import annotations

from datetime import UTC

from tzpipeline.chain import Stage
from tzpipeline.errors import ResultCheck, ResultCheckError, StageName
from tzpipeline.model import ConvertedTime, VerifiedConversion, utc_offset, zone_of


class VerifyStage(Stage[ConvertedTime, VerifiedConversion]):
    """Checks target zone, instant and reading of the result.

    Comparisons run in UTC: `==` with the same zone ignores `fold`.
    """

    name = StageName.VERIFY

    def validate(self, value: ConvertedTime) -> None:
        actual_zone = zone_of(value.target).key
        if actual_zone != value.target_zone.key:
            raise ResultCheckError(ResultCheck.TARGET_ZONE, value.target_zone.key, actual_zone)

        source_instant = value.source.astimezone(UTC)
        target_instant = value.target.astimezone(UTC)
        if source_instant != target_instant:
            raise ResultCheckError(
                ResultCheck.SAME_INSTANT, source_instant.isoformat(), target_instant.isoformat()
            )

        # A reading in a DST gap or with the wrong fold displays the same instant
        # differently than the zone displays it; only the zone's display is output.
        normalized = target_instant.astimezone(value.target_zone)
        if (normalized.date(), normalized.time(), utc_offset(normalized)) != (
            value.target.date(),
            value.target.time(),
            utc_offset(value.target),
        ):
            raise ResultCheckError(
                ResultCheck.NORMALIZED_READING, normalized.isoformat(), value.target.isoformat()
            )

    def _compute(self, value: ConvertedTime) -> VerifiedConversion:
        return VerifiedConversion(
            source=value.source,
            target=value.target,
            resolution=value.resolution,
            day_shift=(value.target.date() - value.source.date()).days,
        )
