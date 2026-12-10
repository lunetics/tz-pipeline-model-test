"""Stufe 5 — ausgeben: das geprüfte Ergebnis in der deklarierten Schreibweise der Ausgabegrenze."""

from __future__ import annotations

from datetime import UTC, datetime

from tzpipeline.chain import Stage
from tzpipeline.errors import StageName, UnnamedZoneError
from tzpipeline.model import FormattedResult, VerifiedConversion, zone_of


def _with_zone(value: datetime) -> str:
    """RFC 9557: RFC-3339-Zeitstempel mit Offset, dahinter die IANA-Zone in Klammern."""
    return f"{value.isoformat()}[{zone_of(value).key}]"


def _utc_with_z(value: datetime) -> str:
    """RFC 3339 in UTC mit `Z`, die kanonische Schreibweise eines instant."""
    return f"{value.astimezone(UTC).isoformat().removesuffix('+00:00')}Z"


class FormatStage(Stage[VerifiedConversion, FormattedResult]):
    """Gibt beide Lesarten mit Offset UND Zonennamen aus, den instant zusätzlich in UTC.

    Ein Offset allein ist keine Zone; eine Ausgabe für Menschen nennt deshalb
    die Zone, deren Offset sie trägt.
    """

    name = StageName.FORMAT

    def validate(self, value: VerifiedConversion) -> None:
        for moment in (value.source, value.target):
            # Typeshed führt `key` als `str`; ZoneInfo.from_file liefert zur Laufzeit None.
            if zone_of(moment).key is None:
                raise UnnamedZoneError

    def _compute(self, value: VerifiedConversion) -> FormattedResult:
        return FormattedResult(
            source=_with_zone(value.source),
            target=_with_zone(value.target),
            instant_utc=_utc_with_z(value.target),
            day_shift=value.day_shift,
            resolution=value.resolution,
        )
