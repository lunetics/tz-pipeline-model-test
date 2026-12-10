"""Error contract of the pipeline: every rejection is its own class with attributes.

The message text is for humans; callers and tests evaluate the attributes,
never the text.
"""

from __future__ import annotations

from datetime import date, time, timedelta
from enum import Enum

from tzpipeline.model import EARLIEST_CONVERTIBLE_DATE, LATEST_CONVERTIBLE_DATE


class StageName(Enum):
    """The stages of the pipeline in execution order."""

    PARSE = "parse"
    LOCALIZE = "localize"
    CONVERT = "convert"
    VERIFY = "verify"
    FORMAT = "format"


class InputField(Enum):
    """Fields of the raw input that an input error refers to."""

    WALL_CLOCK = "wall_clock"
    SOURCE_ZONE = "source_zone"
    TARGET_ZONE = "target_zone"


class ResultCheck(Enum):
    """Checks that the verify stage runs on the reshaped result."""

    TARGET_ZONE = "target_zone"
    SAME_INSTANT = "same_instant"
    NORMALIZED_READING = "normalized_reading"


def _format_offset(offset: timedelta) -> str:
    sign = "-" if offset < timedelta(0) else "+"
    minutes = abs(offset) // timedelta(minutes=1)
    return f"{sign}{minutes // 60:02d}:{minutes % 60:02d}"


class PipelineError(Exception):
    """Base of all pipeline errors; `stage` names the rejecting stage."""

    def __init__(self, message: str, *, stage: StageName) -> None:
        super().__init__(f"[{stage.value}] {message}")
        self.stage = stage


class EmptyInputError(PipelineError):
    """A required field of the raw input is empty or consists only of whitespace."""

    def __init__(self, field: InputField) -> None:
        super().__init__(f"Pflichtfeld {field.value!r} ist leer", stage=StageName.PARSE)
        self.field = field


class InvalidTimeZoneError(PipelineError):
    """The zone name is not an IANA name this pipeline accepts as a local zone."""

    def __init__(self, field: InputField, value: str, reason: str) -> None:
        super().__init__(
            f"{field.value}: {value!r} ist keine gültige IANA-Zone ({reason})",
            stage=StageName.PARSE,
        )
        self.field = field
        self.value = value
        self.reason = reason


class InvalidWallClockError(PipelineError):
    """The text does not match the declared notation or no calendar value."""

    def __init__(self, value: str, reason: str) -> None:
        super().__init__(f"wall_clock {value!r} ungültig: {reason}", stage=StageName.PARSE)
        self.value = value
        self.reason = reason


class NonexistentWallClockError(PipelineError):
    """The wall-clock time falls into a DST gap of the zone and does not exist there."""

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
    """The wall-clock time falls into a DST overlap and stands for two instants."""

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
    """The given offset matches no reading of the wall-clock time in the zone."""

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
    """The value lies so close to year 1 or 9999 that the conversion would overflow."""

    def __init__(self, value: str, *, stage: StageName) -> None:
        super().__init__(
            f"{value} liegt außerhalb des umrechenbaren Bereichs "
            f"({EARLIEST_CONVERTIBLE_DATE.isoformat()} bis {LATEST_CONVERTIBLE_DATE.isoformat()})",
            stage=stage,
        )
        self.value = value


class ResultCheckError(PipelineError):
    """The reshaped result fails a check of the verify stage."""

    def __init__(self, check: ResultCheck, expected: str, actual: str) -> None:
        super().__init__(
            f"Ergebnisprüfung {check.value} fehlgeschlagen: erwartet {expected}, erhalten {actual}",
            stage=StageName.VERIFY,
        )
        self.check = check
        self.expected = expected
        self.actual = actual


class UnnamedZoneError(PipelineError):
    """A zone without an IANA name cannot be named in the output."""

    def __init__(self) -> None:
        super().__init__(
            "Zone ohne IANA-Namen (ZoneInfo.key ist None) kann nicht ausgegeben werden",
            stage=StageName.FORMAT,
        )
