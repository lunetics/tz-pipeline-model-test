"""Stufe 2 — die wall-clock time in der Quellzone als genau einen instant verankern."""

from __future__ import annotations

from datetime import UTC, datetime, timedelta
from typing import TYPE_CHECKING, assert_never

from tzpipeline.chain import Stage
from tzpipeline.errors import (
    AmbiguousWallClockError,
    DateRangeError,
    NonexistentWallClockError,
    OffsetMismatchError,
    StageName,
)
from tzpipeline.model import (
    GapPolicy,
    LocalizedTime,
    OverlapPolicy,
    ParsedInput,
    Resolution,
    WallClockTime,
    is_convertible,
    utc_offset,
)

if TYPE_CHECKING:
    from zoneinfo import ZoneInfo


def _readings(wall_clock: WallClockTime, zone: ZoneInfo) -> tuple[datetime, ...]:
    """Alle Lesarten der wall-clock time in der Zone, früheste zuerst.

    Keine Lesart heißt DST gap, zwei heißen DST overlap.
    """
    readings: dict[datetime, datetime] = {}
    for fold in (0, 1):
        local = datetime.combine(
            wall_clock.calendar_date, wall_clock.time_of_day.replace(fold=fold), tzinfo=zone
        )
        instant = local.astimezone(UTC)
        normalized = instant.astimezone(zone)
        if (normalized.date(), normalized.time()) == (
            wall_clock.calendar_date,
            wall_clock.time_of_day,
        ):
            # Schlüssel in UTC: `==` bei gleicher Zone ignoriert fold, beide Instanzen wären gleich.
            readings[instant] = normalized
    return tuple(readings[instant] for instant in sorted(readings))


def _select_by_offset(readings: tuple[datetime, ...], stated: timedelta, zone_key: str) -> datetime:
    for reading in readings:
        if utc_offset(reading) == stated:
            return reading
    raise OffsetMismatchError(stated, tuple(utc_offset(reading) for reading in readings), zone_key)


class LocalizeStage(Stage[ParsedInput, LocalizedTime]):
    """Entscheidet DST gap und DST overlap nach der konfigurierten Politik, nie nach `fold`.

    Voreinstellung ist für beide Fälle `REJECT`: Ohne ausdrückliche Wahl wird
    nicht geraten. Ein Offset in der Eingabe wählt die passende Lesart und hat
    Vorrang vor `OverlapPolicy`; eine wall-clock time in der DST gap macht er
    nicht gültig.
    """

    name = StageName.LOCALIZE

    def __init__(
        self,
        *,
        gap_policy: GapPolicy = GapPolicy.REJECT,
        overlap_policy: OverlapPolicy = OverlapPolicy.REJECT,
    ) -> None:
        self._gap_policy = gap_policy
        self._overlap_policy = overlap_policy

    def validate(self, value: ParsedInput) -> None:
        if not is_convertible(value.wall_clock.calendar_date):
            raise DateRangeError(value.wall_clock.isoformat(), stage=self.name)
        self._resolve(value)

    def _compute(self, value: ParsedInput) -> LocalizedTime:
        source, resolution = self._resolve(value)
        return LocalizedTime(source=source, target_zone=value.target_zone, resolution=resolution)

    def _resolve(self, value: ParsedInput) -> tuple[datetime, Resolution]:
        readings = _readings(value.wall_clock, value.source_zone)
        if not readings:
            return self._resolve_gap(value)
        if value.stated_offset is not None:
            chosen = _select_by_offset(readings, value.stated_offset, value.source_zone.key)
            return chosen, Resolution.UNIQUE if len(readings) == 1 else Resolution.OFFSET_SELECTED
        if len(readings) == 1:
            return readings[0], Resolution.UNIQUE
        return self._resolve_overlap(value, readings)

    def _resolve_gap(self, value: ParsedInput) -> tuple[datetime, Resolution]:
        wall_clock, zone = value.wall_clock, value.source_zone
        gap_error = NonexistentWallClockError(
            wall_clock.calendar_date, wall_clock.time_of_day, zone.key
        )
        if value.stated_offset is not None:
            raise gap_error
        match self._gap_policy:
            case GapPolicy.REJECT:
                raise gap_error
            case GapPolicy.SHIFT_FORWARD:
                # fold=0 deutet in der Lücke mit dem Offset vor der Umstellung (PEP 495);
                # normalisiert liegt die wall-clock time damit um die Lückenlänge später.
                local = datetime.combine(
                    wall_clock.calendar_date, wall_clock.time_of_day, tzinfo=zone
                )
                return local.astimezone(UTC).astimezone(zone), Resolution.SHIFTED_OUT_OF_GAP
            case _:
                assert_never(self._gap_policy)

    def _resolve_overlap(
        self, value: ParsedInput, readings: tuple[datetime, ...]
    ) -> tuple[datetime, Resolution]:
        match self._overlap_policy:
            case OverlapPolicy.REJECT:
                raise AmbiguousWallClockError(
                    value.wall_clock.calendar_date,
                    value.wall_clock.time_of_day,
                    value.source_zone.key,
                    tuple(utc_offset(reading) for reading in readings),
                )
            case OverlapPolicy.EARLIER:
                return readings[0], Resolution.EARLIER_OF_OVERLAP
            case OverlapPolicy.LATER:
                return readings[-1], Resolution.LATER_OF_OVERLAP
            case _:
                assert_never(self._overlap_policy)
