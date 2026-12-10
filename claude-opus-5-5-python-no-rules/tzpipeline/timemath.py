"""Small, pure helper functions around ``datetime``/``zoneinfo``.

Deliberately without dependencies on other modules of the package, so the
error and stage modules can import them safely.
"""

from datetime import UTC, datetime, timedelta
from zoneinfo import ZoneInfo

_ONE_SECOND = timedelta(seconds=1)
_ONE_MICROSECOND = timedelta(microseconds=1)


def format_utc_offset(offset: timedelta) -> str:
    """Formats a UTC offset as ``±HH:MM`` (``±HH:MM:SS`` with a seconds part).

    Second-accurate offsets occur with historic local times (LMT),
    e.g. Europe/Berlin before 1893 with +00:53:28.
    """
    sign = "-" if offset < timedelta(0) else "+"
    total_seconds = abs(offset) // _ONE_SECOND
    hours, remainder = divmod(total_seconds, 3600)
    minutes, seconds = divmod(remainder, 60)
    text = f"{sign}{hours:02d}:{minutes:02d}"
    if seconds:
        text += f":{seconds:02d}"
    return text


def is_aware(moment: datetime) -> bool:
    """True when ``moment`` has a unique UTC offset."""
    return moment.tzinfo is not None and moment.utcoffset() is not None


def utc_offset_of(moment: datetime) -> timedelta:
    """UTC offset of an aware instant.

    Raises:
        ValueError: if ``moment`` is naive.
    """
    offset = moment.utcoffset()
    if offset is None:
        raise ValueError("utc_offset_of erwartet einen zonenbehafteten Zeitpunkt")
    return offset


def zone_of(moment: datetime) -> ZoneInfo | None:
    """Returns the ZoneInfo of an instant, or None for another/missing tzinfo."""
    tzinfo = moment.tzinfo
    return tzinfo if isinstance(tzinfo, ZoneInfo) else None


def utc_epoch_microseconds(moment: datetime) -> int:
    """Instant as microseconds since 0001-01-01T00:00Z.

    Computes exclusively with ``timedelta`` and therefore – unlike
    ``astimezone(UTC)`` – cannot overflow at the boundaries of the datetime
    range. Suitable for comparing instants across zones.

    Raises:
        ValueError: if ``moment`` is naive.
    """
    wall_since_epoch = moment.replace(tzinfo=None) - datetime.min
    return (wall_since_epoch - utc_offset_of(moment)) // _ONE_MICROSECOND


def round_trips(moment: datetime) -> bool:
    """True when ``moment`` is a genuinely existing, canonical local time.

    The instant is converted to UTC and back into its own zone. If wall time
    and ``fold`` no longer match afterwards, the local time lay in a DST gap
    or carried an ill-fitting ``fold``.

    Raises:
        OverflowError: if the UTC representation lies outside the datetime range.
    """
    zone = moment.tzinfo
    if zone is None:
        raise ValueError("round_trips erwartet einen zonenbehafteten Zeitpunkt")
    back = moment.astimezone(UTC).astimezone(zone)
    return back.replace(tzinfo=None) == moment.replace(tzinfo=None) and back.fold == moment.fold
