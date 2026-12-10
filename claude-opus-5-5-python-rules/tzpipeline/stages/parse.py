"""Stufe 1 — Eingabe validieren: Roheingabe einmal in die typisierte Darstellung überführen."""

from __future__ import annotations

import re
from datetime import date, time, timedelta
from functools import cache
from zoneinfo import ZoneInfo, available_timezones

from tzpipeline.chain import Stage
from tzpipeline.errors import (
    EmptyInputError,
    InputField,
    InvalidTimeZoneError,
    InvalidWallClockError,
    StageName,
)
from tzpipeline.model import ParsedInput, RawInput, WallClockTime

# RFC 3339 mit optionalem Offset; re.ASCII, damit \d keine Unicode-Ziffern (z. B. "２") annimmt.
_WALL_CLOCK_PATTERN = re.compile(
    r"(?P<year>\d{4})-(?P<month>\d{2})-(?P<day>\d{2})"
    r"T(?P<hour>\d{2}):(?P<minute>\d{2})"
    r"(?::(?P<second>\d{2})(?:\.(?P<fraction>\d{1,6}))?)?"
    r"(?P<offset>Z|(?P<sign>[+-])(?P<offset_hour>\d{2}):(?P<offset_minute>\d{2}))?",
    re.ASCII,
)
_DECLARED_NOTATION = "erwartet JJJJ-MM-TTThh:mm[:ss[.ffffff]][Z|±hh:mm]"

# Beide Namen lädt ZoneInfo, keiner bezeichnet einen Ort.
_REJECTED_ZONE_KEYS = {
    "localtime": "Systemzone des Rechners, keine benannte Ortszone",
    "Factory": "IANA-Platzhalter für 'Zone nicht gesetzt'",
}


@cache
def _iana_zone_keys() -> frozenset[str]:
    return frozenset(available_timezones())


def _load_zone(field: InputField, key: str) -> ZoneInfo:
    rejected_reason = _REJECTED_ZONE_KEYS.get(key)
    if rejected_reason is not None:
        raise InvalidTimeZoneError(field, key, rejected_reason)
    if key not in _iana_zone_keys():
        raise InvalidTimeZoneError(field, key, "unbekannter Name, Groß-/Kleinschreibung zählt")
    return ZoneInfo(key)


def _microseconds(fraction: str | None) -> int:
    return 0 if fraction is None else int(fraction.ljust(6, "0"))


def _parse_offset(text: str, match: re.Match[str]) -> timedelta | None:
    if match["offset"] is None:
        return None
    if match["offset"] == "Z":
        return timedelta(0)
    hours, minutes = int(match["offset_hour"]), int(match["offset_minute"])
    if hours > 23 or minutes > 59:
        raise InvalidWallClockError(text, "Offset außerhalb von ±23:59")
    if match["sign"] == "-" and hours == 0 and minutes == 0:
        raise InvalidWallClockError(text, "-00:00 bedeutet nach RFC 3339 'Offset unbekannt'")
    magnitude = timedelta(hours=hours, minutes=minutes)
    return -magnitude if match["sign"] == "-" else magnitude


def _parse_wall_clock(text: str) -> tuple[WallClockTime, timedelta | None]:
    match = _WALL_CLOCK_PATTERN.fullmatch(text)
    if match is None:
        raise InvalidWallClockError(text, _DECLARED_NOTATION)
    second = match["second"]
    try:
        calendar_date = date(int(match["year"]), int(match["month"]), int(match["day"]))
        time_of_day = time(
            int(match["hour"]),
            int(match["minute"]),
            0 if second is None else int(second),
            _microseconds(match["fraction"]),
        )
    except ValueError as err:
        raise InvalidWallClockError(text, str(err)) from err
    return WallClockTime(calendar_date, time_of_day), _parse_offset(text, match)


class ParseStage(Stage[RawInput, ParsedInput]):
    """Vertrauensgrenze der Pipeline: nach dieser Stufe gibt es keinen Rohtext mehr.

    `validate` prüft die Pflichtfelder; die inhaltliche Prüfung ist das Parsen
    selbst ("Parse, don't validate"), damit geprüfte und benutzte Darstellung
    dieselbe sind. Eigene Grammatik statt `datetime.fromisoformat`, weil dessen
    Annahmemenge von der Python-Version abhängt: 3.14 rollt `24:00` still auf
    den Folgetag, 3.11 bis 3.13 lehnen es ab.
    """

    name = StageName.PARSE

    def validate(self, value: RawInput) -> None:
        fields = (
            (InputField.WALL_CLOCK, value.wall_clock),
            (InputField.SOURCE_ZONE, value.source_zone),
            (InputField.TARGET_ZONE, value.target_zone),
        )
        for field, text in fields:
            if not text.strip():
                raise EmptyInputError(field)

    def _compute(self, value: RawInput) -> ParsedInput:
        wall_clock, stated_offset = _parse_wall_clock(value.wall_clock)
        return ParsedInput(
            wall_clock=wall_clock,
            stated_offset=stated_offset,
            source_zone=_load_zone(InputField.SOURCE_ZONE, value.source_zone),
            target_zone=_load_zone(InputField.TARGET_ZONE, value.target_zone),
        )
