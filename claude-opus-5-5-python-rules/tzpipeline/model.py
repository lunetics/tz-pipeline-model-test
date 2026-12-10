"""Werte, die zwischen den Stufen wandern — je Übergang ein eigener Typ.

Jeder Typ trägt genau eine Art von Zeitwert: Die
Roheingabe ist Text, `WallClockTime` ist eine wall-clock time ohne Zone, ab
`LocalizedTime` steht ein aware `datetime` in einer benannten IANA-Zone. Ein
naives `datetime` entsteht in keiner Stufe.
"""

from __future__ import annotations

from dataclasses import dataclass
from datetime import UTC, date, datetime, time, timedelta
from enum import Enum
from zoneinfo import ZoneInfo

# Jeder Offset liegt unter 24 h (tzinfo-Vertrag); ein Tag Abstand zu date.min
# und date.max hält damit jede Umrechnung im darstellbaren Bereich.
EARLIEST_CONVERTIBLE_DATE = date(1, 1, 2)
LATEST_CONVERTIBLE_DATE = date(9999, 12, 30)


class GapPolicy(Enum):
    """Was mit einer wall-clock time in einer DST gap geschieht."""

    REJECT = "reject"
    SHIFT_FORWARD = "shift_forward"


class OverlapPolicy(Enum):
    """Welche Instanz einer wall-clock time im DST overlap gilt."""

    REJECT = "reject"
    EARLIER = "earlier"
    LATER = "later"


class Resolution(Enum):
    """Wie die wall-clock time in der Quellzone zu genau einem instant wurde."""

    UNIQUE = "unique"
    OFFSET_SELECTED = "offset_selected"
    EARLIER_OF_OVERLAP = "earlier_of_overlap"
    LATER_OF_OVERLAP = "later_of_overlap"
    SHIFTED_OUT_OF_GAP = "shifted_out_of_gap"


def zone_of(value: datetime) -> ZoneInfo:
    """Die IANA-Zone eines aware Werts; ein Offset ohne Zone wird abgewiesen."""
    zone = value.tzinfo
    if not isinstance(zone, ZoneInfo):
        raise TypeError(f"erwartet tzinfo vom Typ ZoneInfo, erhalten {zone!r}")
    return zone


def utc_offset(value: datetime) -> timedelta:
    """Der Offset eines aware Werts; ein naiver Wert wird abgewiesen."""
    offset = value.utcoffset()
    if offset is None:
        raise TypeError(f"naiver datetime ohne Offset: {value!r}")
    return offset


def is_convertible(calendar_date: date) -> bool:
    """Ob ein Wert an diesem Tag in jede Zone umgerechnet werden kann."""
    return EARLIEST_CONVERTIBLE_DATE <= calendar_date <= LATEST_CONVERTIBLE_DATE


@dataclass(frozen=True, slots=True)
class RawInput:
    """Die Eingabe, so wie sie von außen kommt: drei unbehandelte Texte."""

    wall_clock: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True, slots=True)
class WallClockTime:
    """Eine wall-clock time ohne Zone: calendar date plus time of day."""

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
    """Ausgang der Parse-Stufe: typisierte Werte, Zonen geladen."""

    wall_clock: WallClockTime
    stated_offset: timedelta | None
    source_zone: ZoneInfo
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class LocalizedTime:
    """Ausgang der Localize-Stufe: die wall-clock time als genau ein instant in Zone A."""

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
    """Ausgang der Convert-Stufe; `target_zone` ist die angeforderte Zone für die Prüfung."""

    source: datetime
    target: datetime
    target_zone: ZoneInfo
    resolution: Resolution

    def __post_init__(self) -> None:
        zone_of(self.source)
        zone_of(self.target)


@dataclass(frozen=True, slots=True)
class VerifiedConversion:
    """Ausgang der Verify-Stufe: nur ein geprüftes Ergebnis erreicht die Ausgabe.

    `day_shift` ist der Abstand der calendar dates in Zone A und Zone B
    (-1 = Vortag, +1 = Folgetag), keine duration.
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
    """Ausgang der Format-Stufe: die Texte der Ausgabegrenze."""

    source: str
    target: str
    instant_utc: str
    day_shift: int
    resolution: Resolution
