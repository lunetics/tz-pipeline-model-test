"""Values travelling between the stages — one type per transition.

Each type carries exactly one kind of time value: the raw input is text,
`WallClockTime` is a wall-clock time without zone, from `LocalizedTime` on an
aware `datetime` stands in a named IANA zone. A naive `datetime` is created
in no stage.
"""

from __future__ import annotations

from dataclasses import dataclass
from datetime import UTC, date, datetime, time, timedelta
from enum import Enum
from zoneinfo import ZoneInfo

# Every offset is below 24 h (tzinfo contract); one day of distance to date.min
# and date.max thus keeps every conversion inside the representable range.
EARLIEST_CONVERTIBLE_DATE = date(1, 1, 2)
LATEST_CONVERTIBLE_DATE = date(9999, 12, 30)


class GapPolicy(Enum):
    """What happens to a wall-clock time inside a DST gap."""

    REJECT = "reject"
    SHIFT_FORWARD = "shift_forward"


class OverlapPolicy(Enum):
    """Which instance of a wall-clock time counts in a DST overlap."""

    REJECT = "reject"
    EARLIER = "earlier"
    LATER = "later"


class Resolution(Enum):
    """How the wall-clock time became exactly one instant in the source zone."""

    UNIQUE = "unique"
    OFFSET_SELECTED = "offset_selected"
    EARLIER_OF_OVERLAP = "earlier_of_overlap"
    LATER_OF_OVERLAP = "later_of_overlap"
    SHIFTED_OUT_OF_GAP = "shifted_out_of_gap"


def zone_of(value: datetime) -> ZoneInfo:
    """The IANA zone of an aware value; an offset without a zone is rejected."""
    zone = value.tzinfo
    if not isinstance(zone, ZoneInfo):
        raise TypeError(f"erwartet tzinfo vom Typ ZoneInfo, erhalten {zone!r}")
    return zone


def utc_offset(value: datetime) -> timedelta:
    """The offset of an aware value; a naive value is rejected."""
    offset = value.utcoffset()
    if offset is None:
        raise TypeError(f"naiver datetime ohne Offset: {value!r}")
    return offset


def is_convertible(calendar_date: date) -> bool:
    """Whether a value on this day can be converted into any zone."""
    return EARLIEST_CONVERTIBLE_DATE <= calendar_date <= LATEST_CONVERTIBLE_DATE


@dataclass(frozen=True, slots=True)
class RawInput:
    """The input as it comes from the outside: three untreated texts."""

    wall_clock: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True, slots=True)
class WallClockTime:
    """A wall-clock time without zone: calendar date plus time of day."""

    calendar_date: date
    time_of_day: time

    def __post_init__(self) -> None:
        if self.time_of_day.tzinfo is not None:
            raise ValueError("time_of_day einer wall-clock time trägt keine Zone")
        if self.time_of_day.fold != 0:
            raise ValueError("fold entscheidet erst die Localize-Stufe in einer Zone")

    def isoformat(self) -> str:
        return f"{self.calendar_date.isoformat()}T{self.time_of_day.isoformat()}"


@dataclass(frozen=True, slots=True)
class ParsedInput:
    """Output of the parse stage: typed values, zones loaded."""

    wall_clock: WallClockTime
    stated_offset: timedelta | None
    source_zone: ZoneInfo
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class LocalizedTime:
    """Output of the localize stage: the wall-clock time as exactly one instant in zone A."""

    source: datetime
    target_zone: ZoneInfo
    resolution: Resolution

    def __post_init__(self) -> None:
        zone_of(self.source)

    @property
    def instant(self) -> datetime:
        return self.source.astimezone(UTC)


@dataclass(frozen=True, slots=True)
class ConvertedTime:
    """Output of the convert stage; `target_zone` is the requested zone for the check."""

    source: datetime
    target: datetime
    target_zone: ZoneInfo
    resolution: Resolution

    def __post_init__(self) -> None:
        zone_of(self.source)
        zone_of(self.target)


@dataclass(frozen=True, slots=True)
class VerifiedConversion:
    """Output of the verify stage: only a verified result reaches the output.

    `day_shift` is the distance of the calendar dates in zone A and zone B
    (-1 = previous day, +1 = next day), no duration.
    """

    source: datetime
    target: datetime
    resolution: Resolution
    day_shift: int

    def __post_init__(self) -> None:
        zone_of(self.source)
        zone_of(self.target)


@dataclass(frozen=True, slots=True)
class FormattedResult:
    """Output of the format stage: the texts of the output boundary."""

    source: str
    target: str
    instant_utc: str
    day_shift: int
    resolution: Resolution
