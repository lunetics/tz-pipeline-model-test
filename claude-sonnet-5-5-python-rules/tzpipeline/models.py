"""Value types that travel between the stages. All immutable."""

from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime, timedelta
from enum import Enum
from zoneinfo import ZoneInfo


class GapPolicy(Enum):
    """Handling of a wall-clock time that does not exist in a DST gap."""

    REJECT = "reject"
    SHIFT_FORWARD = "shift_forward"  # shift the gap forward, 02:30 -> 03:30


class OverlapPolicy(Enum):
    """Handling of a wall-clock time that exists twice in a DST overlap."""

    REJECT = "reject"
    EARLIEST = "earliest"  # first instance (daylight-saving offset)
    LATEST = "latest"  # second instance (standard-time offset)


@dataclass(frozen=True, slots=True)
class ConversionRequest:
    """Raw input at the boundary: all unvalidated strings."""

    timestamp: str
    source_zone: str
    target_zone: str
    gap_policy: GapPolicy = GapPolicy.REJECT
    overlap_policy: OverlapPolicy = OverlapPolicy.REJECT


@dataclass(frozen=True, slots=True)
class ValidatedInput:
    """Stage 1 -> 2. `wall_time` is deliberately naive: the reading of a clock without
    zone (local appointment). `offset` is set when the input carried an offset."""

    wall_time: datetime
    offset: timedelta | None
    source_zone: ZoneInfo
    target_zone: ZoneInfo
    gap_policy: GapPolicy
    overlap_policy: OverlapPolicy


@dataclass(frozen=True, slots=True)
class ResolvedInstant:
    """Stage 2 -> 3. `instant` is aware UTC; `source_local` the same moment in the source zone."""

    instant: datetime
    source_local: datetime
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class ConvertedTime:
    """Stage 3 -> 4 (and 4 -> 5 after passing the counter-check)."""

    instant: datetime
    source_local: datetime
    target_local: datetime


@dataclass(frozen=True, slots=True)
class ConversionResult:
    """Output of the chain. One notation per purpose: machine-readable UTC with `Z`,
    human-readable the offset of the named target zone plus the zone name."""

    instant_utc: str
    source_local: str
    target_local: str
    target_zone: str
    target_offset_seconds: int
    date_shift_days: int  # Calendar day of target minus calendar day of source (midnight overflow)
