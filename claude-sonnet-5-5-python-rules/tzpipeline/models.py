"""Werttypen, die zwischen den Stufen wandern. Alle unveränderlich."""

from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime, timedelta
from enum import Enum
from zoneinfo import ZoneInfo


class GapPolicy(Enum):
    """Umgang mit einer wall-clock time, die in einem DST gap nicht existiert."""

    REJECT = "reject"
    SHIFT_FORWARD = "shift_forward"  # um die Lücke nach vorn, 02:30 -> 03:30


class OverlapPolicy(Enum):
    """Umgang mit einer wall-clock time, die in einem DST overlap doppelt existiert."""

    REJECT = "reject"
    EARLIEST = "earliest"  # erste Instanz (Sommerzeit-Offset)
    LATEST = "latest"  # zweite Instanz (Normalzeit-Offset)


@dataclass(frozen=True, slots=True)
class ConversionRequest:
    """Rohe Eingabe an der Grenze: alles ungeprüfte Strings."""

    timestamp: str
    source_zone: str
    target_zone: str
    gap_policy: GapPolicy = GapPolicy.REJECT
    overlap_policy: OverlapPolicy = OverlapPolicy.REJECT


@dataclass(frozen=True, slots=True)
class ValidatedInput:
    """Stufe 1 -> 2. `wall_time` ist bewusst naiv: die Ablesung einer Uhr ohne Zone
    (local appointment). `offset` ist gesetzt, wenn der Eingang einen Offset trug."""

    wall_time: datetime
    offset: timedelta | None
    source_zone: ZoneInfo
    target_zone: ZoneInfo
    gap_policy: GapPolicy
    overlap_policy: OverlapPolicy


@dataclass(frozen=True, slots=True)
class ResolvedInstant:
    """Stufe 2 -> 3. `instant` ist aware UTC; `source_local` derselbe Moment in der Quellzone."""

    instant: datetime
    source_local: datetime
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class ConvertedTime:
    """Stufe 3 -> 4 (und 4 -> 5 nach bestandener Gegenprobe)."""

    instant: datetime
    source_local: datetime
    target_local: datetime


@dataclass(frozen=True, slots=True)
class ConversionResult:
    """Ausgabe der Kette. Eine Schreibweise je Zweck: maschinell UTC mit `Z`,
    menschlich der Offset der benannten Zielzone samt Zonenname."""

    instant_utc: str
    source_local: str
    target_local: str
    target_zone: str
    target_offset_seconds: int
    date_shift_days: int  # Kalendertag Ziel minus Kalendertag Quelle (Mitternachtsüberlauf)
