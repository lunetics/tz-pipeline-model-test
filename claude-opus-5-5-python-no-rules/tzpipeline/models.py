"""Immutable carriers between the pipeline stages, plus policies.

Every stage has its own input and output type. The order of the chain is
thus already statically type-checked: a stage can only be hung onto a
predecessor whose output type it accepts as its input.

Datenfluss::

    ConversionRequest ─parse→ ParsedRequest ─localize→ LocalizedTime
        ─convert→ ConvertedTime ─verify→ VerifiedConversion ─format→ FormattedResult
"""

from dataclasses import dataclass
from datetime import datetime, timedelta
from enum import Enum
from zoneinfo import ZoneInfo

# --------------------------------------------------------------------------
# Policies for DST transitions
# --------------------------------------------------------------------------


class AmbiguousTimePolicy(Enum):
    """Handling of local times that occur twice at the fall back."""

    RAISE = "raise"
    """Raise an error (default): no silent assumption."""
    EARLIER = "earlier"
    """Pick the first occurrence (``fold=0``, still summer time)."""
    LATER = "later"
    """Pick the second occurrence (``fold=1``, already standard time)."""


class NonexistentTimePolicy(Enum):
    """Handling of local times skipped at the spring forward."""

    RAISE = "raise"
    """Raise an error (default): no silent assumption."""
    SHIFT_FORWARD = "shift-forward"
    """Shift forward by the length of the gap (02:30 → 03:30)."""


class LocalTimeResolution(Enum):
    """Records how the source local time was mapped to an instant."""

    UNIQUE = "eindeutig"
    OFFSET_DISAMBIGUATED = "mehrdeutig, durch Offset im Zeitstempel aufgelöst"
    AMBIGUOUS_EARLIER = "mehrdeutig, erstes Vorkommen gewählt (Policy EARLIER)"
    AMBIGUOUS_LATER = "mehrdeutig, zweites Vorkommen gewählt (Policy LATER)"
    GAP_SHIFTED_FORWARD = "in Zeitumstellungslücke, nach vorn verschoben (Policy SHIFT_FORWARD)"


# --------------------------------------------------------------------------
# Stage carriers
# --------------------------------------------------------------------------


@dataclass(frozen=True, slots=True)
class ConversionRequest:
    """Raw, unvalidated input – as it comes from the outside.

    Attributes:
        timestamp: ISO-8601 date with time as local time of the source
            zone, optionally with UTC offset (e.g. ``2026-10-25T02:30+01:00``).
        source_zone: IANA name of the source zone (zone A), e.g. ``Europe/Berlin``.
        target_zone: IANA name of the target zone (zone B), e.g. ``Asia/Tokyo``.
    """

    timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True, slots=True)
class ParsedRequest:
    """Syntactically valid input: parsed wall time and resolved zones.

    Attributes:
        wall_time: naive wall time of the source zone.
        utc_offset: offset explicitly given in the timestamp, else None.
        source_zone: source zone.
        target_zone: target zone.
    """

    wall_time: datetime
    utc_offset: timedelta | None
    source_zone: ZoneInfo
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class LocalizedTime:
    """Unique instant in the source zone.

    Attributes:
        moment: aware instant, ``tzinfo`` is the source zone.
        target_zone: target zone for the next stage.
        resolution: how DST transitions were handled during the mapping.
    """

    moment: datetime
    target_zone: ZoneInfo
    resolution: LocalTimeResolution


@dataclass(frozen=True, slots=True)
class ConvertedTime:
    """Result of the conversion, not yet verified.

    Attributes:
        source: instant in the source zone.
        target: the same instant in the target zone.
        target_zone: requested target zone (to cross-check ``target``).
        resolution: carried over unchanged from :class:`LocalizedTime`.
    """

    source: datetime
    target: datetime
    target_zone: ZoneInfo
    resolution: LocalTimeResolution


@dataclass(frozen=True, slots=True)
class VerifiedConversion:
    """Verified conversion result.

    Attributes:
        source: instant in the source zone.
        target: the same instant in the target zone.
        resolution: mapping of the source local time.
        day_shift: calendar days between source and target date
            (+1 = target is the next day, -1 = the previous day, 0 = same day).
    """

    source: datetime
    target: datetime
    resolution: LocalTimeResolution
    day_shift: int


@dataclass(frozen=True, slots=True)
class FormattedResult:
    """Output-ready result.

    Attributes:
        conversion: the underlying verified result.
        iso: machine-readable target instant (ISO 8601 with offset).
        display: human-readable line for zone B incl. day shift and hints.
    """

    conversion: VerifiedConversion
    iso: str
    display: str

    def __str__(self) -> str:
        return self.display
