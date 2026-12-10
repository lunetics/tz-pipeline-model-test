"""Stufe 4 — Ergebnis prüfen: nur ein Ergebnis, das zur Anforderung passt, erreicht die Ausgabe."""

from __future__ import annotations

from datetime import UTC

from tzpipeline.chain import Stage
from tzpipeline.errors import ResultCheck, ResultCheckError, StageName
from tzpipeline.model import ConvertedTime, VerifiedConversion, utc_offset, zone_of


class VerifyStage(Stage[ConvertedTime, VerifiedConversion]):
    """Prüft Zielzone, instant und Lesart des Ergebnisses.

    Vergleiche laufen in UTC: `==` bei gleicher Zone ignoriert `fold`.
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

        # Eine Lesart in einer DST gap oder mit falschem fold zeigt denselben instant
        # anders an, als die Zone ihn anzeigt; auszugeben ist nur die Anzeige der Zone.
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
