"""Typed error hierarchy of the time-zone pipeline.

Every domain error is its own class so callers can react selectively
(``except InvalidTimezoneError``) instead of parsing message texts. All
errors inherit from :class:`PipelineError`; the pipeline stage in which an
error occurred is recorded in ``PipelineError.stage`` while passing through
``Stage.run``.

Hierarchie::

    PipelineError
    ├── InputError                    input unusable on the domain side
    │   ├── EmptyInputError
    │   ├── InvalidTimestampError
    │   ├── InvalidTimezoneError
    │   ├── OffsetMismatchError
    │   └── LocalTimeError            local time collides with a DST transition
    │       ├── NonexistentLocalTimeError
    │       └── AmbiguousLocalTimeError
    ├── DateOverflowError             result outside the datetime range
    ├── StageContractError            stage received data violating its contract
    └── ResultVerificationError       result verification failed
"""

from datetime import datetime, timedelta

from tzpipeline.timemath import format_utc_offset


class PipelineError(Exception):
    """Base class of all pipeline errors."""

    def __init__(self, message: str) -> None:
        super().__init__(message)
        self.message = message
        # Set by Stage.run; None as long as the error has not yet passed
        # through a stage (e.g. created directly in a test).
        self.stage: str | None = None

    def __str__(self) -> str:
        if self.stage is None:
            return self.message
        return f"[{self.stage}] {self.message}"


# --------------------------------------------------------------------------
# Input errors
# --------------------------------------------------------------------------


class InputError(PipelineError):
    """The input is unusable on the domain side; the caller must fix it."""


class EmptyInputError(InputError):
    """A required field is empty or consists only of whitespace."""

    def __init__(self, field_name: str) -> None:
        super().__init__(f"Pflichtfeld '{field_name}' ist leer.")
        self.field_name = field_name


class InvalidTimestampError(InputError):
    """The timestamp is not a valid ISO 8601 date with time."""

    def __init__(self, value: str, reason: str) -> None:
        super().__init__(f"Ungültiger Zeitstempel {value!r}: {reason}")
        self.value = value
        self.reason = reason


class InvalidTimezoneError(InputError):
    """The zone name is unknown or invalid in the IANA time-zone database."""

    def __init__(self, field_name: str, zone_name: str, reason: str) -> None:
        super().__init__(f"Ungültige Zeitzone {zone_name!r} in Feld '{field_name}': {reason}")
        self.field_name = field_name
        self.zone_name = zone_name
        self.reason = reason


class OffsetMismatchError(InputError):
    """The UTC offset given in the timestamp does not match the source zone."""

    def __init__(
        self,
        wall_time: datetime,
        zone_key: str,
        given_offset: timedelta,
        zone_offset: timedelta,
    ) -> None:
        super().__init__(
            f"Offset UTC{format_utc_offset(given_offset)} passt nicht zu "
            f"{zone_key}: Für diesen Zeitpunkt gilt dort "
            f"UTC{format_utc_offset(zone_offset)} "
            f"(Ortszeit {wall_time.isoformat(sep=' ')})."
        )
        self.wall_time = wall_time
        self.zone_key = zone_key
        self.given_offset = given_offset
        self.zone_offset = zone_offset


class LocalTimeError(InputError):
    """Base class for local times that fail at a DST transition."""

    def __init__(
        self,
        message: str,
        wall_time: datetime,
        zone_key: str,
        offset_before: timedelta,
        offset_after: timedelta,
    ) -> None:
        super().__init__(message)
        self.wall_time = wall_time
        self.zone_key = zone_key
        self.offset_before = offset_before
        self.offset_after = offset_after


class NonexistentLocalTimeError(LocalTimeError):
    """The local time falls into a gap (e.g. the switch to summer time)."""

    def __init__(
        self,
        wall_time: datetime,
        zone_key: str,
        offset_before: timedelta,
        offset_after: timedelta,
    ) -> None:
        super().__init__(
            f"Ortszeit {wall_time.isoformat(sep=' ')} existiert in {zone_key} "
            f"nicht (Zeitumstellung UTC{format_utc_offset(offset_before)} → "
            f"UTC{format_utc_offset(offset_after)}).",
            wall_time,
            zone_key,
            offset_before,
            offset_after,
        )


class AmbiguousLocalTimeError(LocalTimeError):
    """The local time occurs twice (e.g. the switch back to standard time)."""

    def __init__(
        self,
        wall_time: datetime,
        zone_key: str,
        offset_before: timedelta,
        offset_after: timedelta,
    ) -> None:
        super().__init__(
            f"Ortszeit {wall_time.isoformat(sep=' ')} ist in {zone_key} "
            f"mehrdeutig (UTC{format_utc_offset(offset_before)} oder "
            f"UTC{format_utc_offset(offset_after)}). Offset im Zeitstempel "
            f"angeben oder eine AmbiguousTimePolicy wählen.",
            wall_time,
            zone_key,
            offset_before,
            offset_after,
        )


# --------------------------------------------------------------------------
# Processing errors
# --------------------------------------------------------------------------


class DateOverflowError(PipelineError):
    """The (intermediate) result lies outside datetime.min … datetime.max."""

    def __init__(self, description: str) -> None:
        super().__init__(f"Datumsbereich überschritten: {description} (erlaubt: Jahr 1 bis 9999).")
        self.description = description


class StageContractError(PipelineError):
    """A stage received input data violating its contract.

    Does not occur in a correctly chained standard pipeline; it protects
    every stage when it is used standalone or with foreign predecessors.
    """


class ResultVerificationError(PipelineError):
    """The verification of the conversion result found an inconsistency."""
