"""Stage 5 — output: the verified result in the declared notation of the output boundary."""

from __future__ import annotations

from datetime import UTC, datetime

from tzpipeline.chain import Stage
from tzpipeline.errors import StageName, UnnamedZoneError
from tzpipeline.model import FormattedResult, VerifiedConversion, zone_of


def _with_zone(value: datetime) -> str:
    """RFC 9557: RFC 3339 timestamp with offset, followed by the IANA zone in brackets."""
    return f"{value.isoformat()}[{zone_of(value).key}]"


def _utc_with_z(value: datetime) -> str:
    """RFC 3339 in UTC with `Z`, the canonical notation of an instant."""
    return f"{value.astimezone(UTC).isoformat().removesuffix('+00:00')}Z"


class FormatStage(Stage[VerifiedConversion, FormattedResult]):
    """Outputs both readings with offset AND zone name, the instant additionally in UTC.

    An offset alone is not a zone; an output for humans therefore names the
    zone whose offset it carries.
    """

    name = StageName.FORMAT

    def validate(self, value: VerifiedConversion) -> None:
        for moment in (value.source, value.target):
            # Typeshed types `key` as `str`; ZoneInfo.from_file returns None at runtime.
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
