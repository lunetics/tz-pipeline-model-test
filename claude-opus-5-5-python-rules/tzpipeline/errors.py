"""Fehlervertrag der Pipeline: jede Abweisung ist eine eigene Klasse mit Attributen.

Der Meldungstext ist für Menschen; Aufrufer und Tests werten die Attribute aus,
nie den Text.
"""

from __future__ import annotations

from datetime import date, time, timedelta
from enum import Enum

from tzpipeline.model import EARLIEST_CONVERTIBLE_DATE, LATEST_CONVERTIBLE_DATE


class StageName(Enum):
    """Die Stufen der Pipeline in Ausführungsreihenfolge."""

    PARSE = "parse"
    LOCALIZE = "localize"
    CONVERT = "convert"
    VERIFY = "verify"
    FORMAT = "format"


class InputField(Enum):
    """Felder der Roheingabe, auf die sich ein Eingabefehler bezieht."""

    WALL_CLOCK = "wall_clock"
    SOURCE_ZONE = "source_zone"
    TARGET_ZONE = "target_zone"


class ResultCheck(Enum):
    """Prüfungen, die die Verify-Stufe am umgeformten Ergebnis ausführt."""

    TARGET_ZONE = "target_zone"
    SAME_INSTANT = "same_instant"
    NORMALIZED_READING = "normalized_reading"


def _format_offset(offset: timedelta) -> str:
    sign = "-" if offset < timedelta(0) else "+"
    minutes = abs(offset) // timedelta(minutes=1)
    return f"{sign}{minutes // 60:02d}:{minutes % 60:02d}"


class PipelineError(Exception):
    """Basis aller Fehler der Pipeline; `stage` nennt die abweisende Stufe."""

    def __init__(self, message: str, *, stage: StageName) -> None:
        super().__init__(f"[{stage.value}] {message}")
        self.stage = stage


class EmptyInputError(PipelineError):
    """Ein Pflichtfeld der Roheingabe ist leer oder besteht nur aus Leerraum."""

    def __init__(self, field: InputField) -> None:
        super().__init__(f"Pflichtfeld {field.value!r} ist leer", stage=StageName.PARSE)
        self.field = field


class InvalidTimeZoneError(PipelineError):
    """Der Zonenname ist kein IANA-Name, den diese Pipeline als Ortszone annimmt."""

    def __init__(self, field: InputField, value: str, reason: str) -> None:
        super().__init__(
            f"{field.value}: {value!r} ist keine gültige IANA-Zone ({reason})",
            stage=StageName.PARSE,
        )
        self.field = field
        self.value = value
        self.reason = reason


class InvalidWallClockError(PipelineError):
    """Der Text entspricht nicht der deklarierten Schreibweise oder keinem Kalenderwert."""

    def __init__(self, value: str, reason: str) -> None:
        super().__init__(f"wall_clock {value!r} ungültig: {reason}", stage=StageName.PARSE)
        self.value = value
        self.reason = reason


class NonexistentWallClockError(PipelineError):
    """Die wall-clock time fällt in eine DST gap der Zone und existiert dort nicht."""

    def __init__(self, calendar_date: date, time_of_day: time, zone_key: str) -> None:
        super().__init__(
            f"{calendar_date.isoformat()}T{time_of_day.isoformat()} existiert in "
            f"{zone_key} nicht (DST gap)",
            stage=StageName.LOCALIZE,
        )
        self.calendar_date = calendar_date
        self.time_of_day = time_of_day
        self.zone_key = zone_key


class AmbiguousWallClockError(PipelineError):
    """Die wall-clock time fällt in einen DST overlap und steht für zwei instants."""

    def __init__(
        self,
        calendar_date: date,
        time_of_day: time,
        zone_key: str,
        offsets: tuple[timedelta, ...],
    ) -> None:
        listed = ", ".join(_format_offset(offset) for offset in offsets)
        super().__init__(
            f"{calendar_date.isoformat()}T{time_of_day.isoformat()} ist in {zone_key} "
            f"mehrdeutig (DST overlap, Offsets {listed}); Offset angeben oder "
            f"OverlapPolicy wählen",
            stage=StageName.LOCALIZE,
        )
        self.calendar_date = calendar_date
        self.time_of_day = time_of_day
        self.zone_key = zone_key
        self.offsets = offsets


class OffsetMismatchError(PipelineError):
    """Der angegebene Offset passt zu keiner Lesart der wall-clock time in der Zone."""

    def __init__(
        self,
        stated: timedelta,
        valid: tuple[timedelta, ...],
        zone_key: str,
    ) -> None:
        listed = ", ".join(_format_offset(offset) for offset in valid)
        super().__init__(
            f"Offset {_format_offset(stated)} passt nicht zu {zone_key} (gültig: {listed})",
            stage=StageName.LOCALIZE,
        )
        self.stated = stated
        self.valid = valid
        self.zone_key = zone_key


class DateRangeError(PipelineError):
    """Der Wert liegt so nah an Jahr 1 oder 9999, dass die Umrechnung überliefe."""

    def __init__(self, value: str, *, stage: StageName) -> None:
        super().__init__(
            f"{value} liegt außerhalb des umrechenbaren Bereichs "
            f"({EARLIEST_CONVERTIBLE_DATE.isoformat()} bis {LATEST_CONVERTIBLE_DATE.isoformat()})",
            stage=stage,
        )
        self.value = value


class ResultCheckError(PipelineError):
    """Das umgeformte Ergebnis besteht eine Prüfung der Verify-Stufe nicht."""

    def __init__(self, check: ResultCheck, expected: str, actual: str) -> None:
        super().__init__(
            f"Ergebnisprüfung {check.value} fehlgeschlagen: erwartet {expected}, erhalten {actual}",
            stage=StageName.VERIFY,
        )
        self.check = check
        self.expected = expected
        self.actual = actual


class UnnamedZoneError(PipelineError):
    """Eine Zone ohne IANA-Namen lässt sich in der Ausgabe nicht nennen."""

    def __init__(self) -> None:
        super().__init__(
            "Zone ohne IANA-Namen (ZoneInfo.key ist None) kann nicht ausgegeben werden",
            stage=StageName.FORMAT,
        )
