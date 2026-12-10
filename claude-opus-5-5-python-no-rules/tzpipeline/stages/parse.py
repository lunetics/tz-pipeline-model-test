"""Stage 1: validate and parse the raw input."""

from datetime import date, datetime
from functools import cache
from typing import ClassVar
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError, available_timezones

from tzpipeline.errors import EmptyInputError, InvalidTimestampError, InvalidTimezoneError
from tzpipeline.models import ConversionRequest, ParsedRequest
from tzpipeline.stage import Stage


class ParseStage(Stage[ConversionRequest, ParsedRequest]):
    """Checks the required fields, parses the timestamp and resolves both zones.

    * Surrounding whitespace is removed in all fields.
    * Timestamp: ISO 8601 (``datetime.fromisoformat``), time is required.
      An optional UTC offset is passed separately and only checked against
      the source zone in the next stage.
    * Zones: IANA names in exact spelling (``Europe/Berlin``),
      matched against ``zoneinfo.available_timezones()``.
    """

    name: ClassVar[str] = "parse"

    def validate(self, data: ConversionRequest) -> None:
        for field_name, value in (
            ("timestamp", data.timestamp),
            ("source_zone", data.source_zone),
            ("target_zone", data.target_zone),
        ):
            if not value.strip():
                raise EmptyInputError(field_name)

    def compute(self, data: ConversionRequest) -> ParsedRequest:
        parsed = _parse_timestamp(data.timestamp.strip())
        return ParsedRequest(
            wall_time=parsed.replace(tzinfo=None),
            utc_offset=parsed.utcoffset(),
            source_zone=_resolve_zone("source_zone", data.source_zone.strip()),
            target_zone=_resolve_zone("target_zone", data.target_zone.strip()),
        )


def _parse_timestamp(text: str) -> datetime:
    if _is_date_only(text):
        raise InvalidTimestampError(text, "Uhrzeit fehlt (erwartet z. B. 2026-03-29T14:30).")
    try:
        return datetime.fromisoformat(text)
    except ValueError as error:
        raise InvalidTimestampError(text, f"kein gültiges ISO-8601-Datum ({error}).") from error


def _is_date_only(text: str) -> bool:
    # fromisoformat also accepts plain dates and silently appends
    # 00:00 – that silent assumption is exactly what we do not want.
    try:
        date.fromisoformat(text)
    except ValueError:
        return False
    return True


def _resolve_zone(field_name: str, zone_name: str) -> ZoneInfo:
    # Exact match against the zone list instead of only ZoneInfo(...): on
    # case-insensitive file systems (macOS) "europe/berlin" would otherwise
    # load, under Linux it would not. Paths like "../x" are also filtered out
    # here, before the file system is touched.
    if zone_name not in _known_zone_keys():
        raise InvalidTimezoneError(
            field_name, zone_name, "in der IANA-Zeitzonendatenbank nicht gefunden."
        )
    try:
        return ZoneInfo(zone_name)
    except (ZoneInfoNotFoundError, ValueError, OSError) as error:
        # Listed, but not loadable (e.g. missing read permissions, corrupt file).
        raise InvalidTimezoneError(field_name, zone_name, f"nicht ladbar ({error}).") from error


@cache
def _known_zone_keys() -> frozenset[str]:
    """All zone keys of the database; determined once (directory scan)."""
    return frozenset(available_timezones())
