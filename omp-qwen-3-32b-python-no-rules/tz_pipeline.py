"""Timezone pipeline — a timestamp as a chain from zone A to zone B.

A raw input runs through four stages one after another:

    ParseStep        str                 -> datetime          (aware, zone A)
    ConvertStep      datetime            -> Conversion        (same instant, zone B)
    CheckStep        Conversion          -> CheckedConversion (+ TransitionReport)
    FormatStep       CheckedConversion   -> str               (human-readable)

Every stage validates its own input (``validate``) and computes
(``transform``); ``apply`` is the combined entry point for callers.
Errors are thrown typed (``PipelineError`` hierarchy) and never
silently swallowed.

Stdlib only: datetime, zoneinfo, dataclasses, enum, typing.
"""

from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from enum import Enum
from typing import Any, Protocol, Sequence, TypeVar, cast
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

__all__ = [
    # Data types
    "Conversion",
    "CheckedConversion",
    "TransitionReport",
    "OffsetDirection",
    # Errors
    "PipelineError",
    "EmptyInputError",
    "MalformedTimestampError",
    "UnknownZoneError",
    "NaiveTimestampError",
    "InvariantError",
    # Stages + chaining
    "ZoneResolver",
    "ParseStep",
    "ConvertStep",
    "CheckStep",
    "FormatStep",
    "TimestampPipeline",
]


# --------------------------------------------------------------------------
# Data types
# --------------------------------------------------------------------------


class OffsetDirection(Enum):
    """Direction of the offset change between source and target zone."""

    FORWARD = "forward"
    BACKWARD = "backward"
    EQUIVALENT = "equivalent"


@dataclass(frozen=True, slots=True)
class TransitionReport:
    """What the zone change does to the timestamp (visual check)."""

    source_offset: timedelta
    target_offset: timedelta
    offset_delta: timedelta  # target - source
    direction: OffsetDirection
    source_dst: bool | None  # None = zone without a DST concept
    target_dst: bool | None
    date_changed: bool
    date_shift_days: int  # (target date - source date) in days


@dataclass(frozen=True, slots=True)
class Conversion:
    """Result of ``ConvertStep``: the same instant in two zones."""

    original: datetime  # aware, zone A
    converted: datetime  # aware, zone B


@dataclass(frozen=True, slots=True)
class CheckedConversion:
    """Result of ``CheckStep``: verified conversion plus report."""

    conversion: Conversion
    report: TransitionReport


# --------------------------------------------------------------------------
# Errors (typed, visible — no silent swallowing)
# --------------------------------------------------------------------------


class PipelineError(Exception):
    """Base of all pipeline errors; one ``except PipelineError`` catches everything."""


class EmptyInputError(PipelineError):
    """Empty input: ``None``, ``""`` or whitespace only."""

    def __init__(self) -> None:
        super().__init__("empty input: expected a non-empty ISO-8601 timestamp string")


class MalformedTimestampError(PipelineError):
    """Input that cannot be read as an ISO-8601 timestamp."""

    def __init__(self, value: object, reason: str | None = None) -> None:
        detail = f": {reason}" if reason else ""
        super().__init__(f"malformed timestamp {value!r}{detail}")
        self.value = value


class UnknownZoneError(PipelineError):
    """Time zone key not resolvable (e.g. ``"Gotham"``)."""

    def __init__(self, key: object) -> None:
        super().__init__(f"unknown or invalid time zone: {key!r}")
        self.key = key


class NaiveTimestampError(PipelineError):
    """A downstream stage received a timestamp without a time zone."""

    def __init__(self, value: datetime) -> None:
        super().__init__(f"naive timestamp without time zone: {value.isoformat()}")
        self.value = value


class InvariantError(PipelineError):
    """Stage invariant violated (wrong type or changed instant)."""

    def __init__(self, stage: str, detail: str) -> None:
        super().__init__(f"pipeline invariant violated in stage {stage!r}: {detail}")
        self.stage = stage


# --------------------------------------------------------------------------
# Zone resolution
# --------------------------------------------------------------------------


class ZoneResolver:
    """Resolves IANA zone keys; fails typed instead of with a KeyError."""

    @staticmethod
    def resolve(key: str) -> ZoneInfo:
        if not isinstance(key, str) or not key.strip():
            raise UnknownZoneError(key)
        try:
            return ZoneInfo(key)
        except ZoneInfoNotFoundError as exc:
            raise UnknownZoneError(key) from exc


# --------------------------------------------------------------------------
# Internal helpers
# --------------------------------------------------------------------------


def _offset(moment: datetime) -> timedelta:
    """UTC offset of a moment; None (naive) is an error in awareness stages."""
    offset = moment.utcoffset()
    if offset is None:
        raise NaiveTimestampError(moment)
    return offset


def _dst_state(moment: datetime) -> bool | None:
    """True/False for DST zones, None for zones without a DST concept."""
    tzinfo = moment.tzinfo
    if tzinfo is None:
        return None
    delta = tzinfo.dst(moment)
    return None if delta is None else bool(delta)


def _zone_label(moment: datetime) -> str:
    """IANA key, when present (``ZoneInfo.key``), otherwise the abbreviation."""
    key = getattr(moment.tzinfo, "key", None)
    if isinstance(key, str):
        return key
    name = moment.tzname()
    return name if name else "?"


def _offset_label(offset: timedelta) -> str:
    """"+02:00"-style representation of a UTC offset."""
    total_minutes = int(round(offset.total_seconds() / 60))
    sign = "-" if total_minutes < 0 else "+"
    hours, minutes = divmod(abs(total_minutes), 60)
    return f"{sign}{hours:02d}:{minutes:02d}"


def _dst_flag(state: bool | None) -> str:
    if state is None:
        return "n/a"
    return "yes" if state else "no"


# --------------------------------------------------------------------------
# Stage contract
# --------------------------------------------------------------------------

T_in = TypeVar("T_in", contravariant=True)
T_out = TypeVar("T_out", covariant=True)


class PipelineStage(Protocol[T_in, T_out]):
    """One stage: validates its input and computes it onward."""

    name: str

    def apply(self, value: T_in) -> T_out: ...


# --------------------------------------------------------------------------
# Stage 1: validate and parse the input (zone A)
# --------------------------------------------------------------------------


class ParseStep:
    """Raw string -> aware ``datetime`` in the source zone.

    Naive inputs count as wall clock time of the source zone and get
    it zone-specified (fold=0). Explicit offsets are preserved: the
    instant is normalized to the source zone via ``astimezone``.
    """

    name = "parse"

    def __init__(self, source_zone: ZoneInfo) -> None:
        self._source_zone = source_zone

    def validate(self, raw: object) -> None:
        if raw is None or (isinstance(raw, str) and not raw.strip()):
            raise EmptyInputError()
        if not isinstance(raw, str):
            raise MalformedTimestampError(raw, reason=f"expected str, got {type(raw).__name__}")

    def transform(self, raw: str) -> datetime:
        try:
            moment = datetime.fromisoformat(raw.strip())
        except ValueError as exc:
            raise MalformedTimestampError(raw, reason=str(exc)) from exc
        if moment.tzinfo is None:
            return moment.replace(tzinfo=self._source_zone)
        return moment.astimezone(self._source_zone)

    def apply(self, raw: object) -> datetime:
        self.validate(raw)
        return self.transform(cast(str, raw))


# --------------------------------------------------------------------------
# Stage 2: convert into the target zone (zone B)
# --------------------------------------------------------------------------


class ConvertStep:
    """Aware ``datetime`` -> ``Conversion``: the same instant in zone B."""

    name = "convert"

    def __init__(self, target_zone: ZoneInfo) -> None:
        self._target_zone = target_zone

    def validate(self, value: object) -> None:
        if not isinstance(value, datetime):
            raise InvariantError(self.name, f"expected datetime, got {type(value).__name__}")
        if value.tzinfo is None:
            raise NaiveTimestampError(value)

    def transform(self, value: datetime) -> Conversion:
        return Conversion(original=value, converted=value.astimezone(self._target_zone))

    def apply(self, value: object) -> Conversion:
        self.validate(value)
        return self.transform(cast(datetime, value))


# --------------------------------------------------------------------------
# Stage 3: verify the result (instant invariant + report)
# --------------------------------------------------------------------------


class CheckStep:
    """``Conversion`` -> ``CheckedConversion``.

    Checks: both moments aware, same instant (invariant against
    wall-clock copies) — and builds the ``TransitionReport``.
    """

    name = "check"

    def validate(self, value: object) -> None:
        if not isinstance(value, Conversion):
            raise InvariantError(self.name, f"expected Conversion, got {type(value).__name__}")
        if value.original.tzinfo is None:
            raise NaiveTimestampError(value.original)
        if value.converted.tzinfo is None:
            raise NaiveTimestampError(value.converted)
        # Vergleich über UTC: bei fold-sensiblen Operanden (Lücken- und
        # ambigue Wanduhrzeiten) macht ein nacktes ``==`` zwei Datetimes
        # strenger (PEP 495: verlangt dann tzinfo-Gleichheit). Die
        # Invariante ist "gleicher Instant" — genau das sagt dieser Test.
        if value.original.astimezone(timezone.utc) != value.converted.astimezone(timezone.utc):
            raise InvariantError(
                self.name,
                f"instant changed during conversion: "
                f"{value.original.isoformat()} != {value.converted.isoformat()}",
            )

    def transform(self, value: Conversion) -> CheckedConversion:
        source, target = value.original, value.converted
        source_offset = _offset(source)
        target_offset = _offset(target)
        offset_delta = target_offset - source_offset
        if offset_delta > timedelta(0):
            direction = OffsetDirection.FORWARD
        elif offset_delta < timedelta(0):
            direction = OffsetDirection.BACKWARD
        else:
            direction = OffsetDirection.EQUIVALENT
        date_shift = (target.date() - source.date()).days
        report = TransitionReport(
            source_offset=source_offset,
            target_offset=target_offset,
            offset_delta=offset_delta,
            direction=direction,
            source_dst=_dst_state(source),
            target_dst=_dst_state(target),
            date_changed=date_shift != 0,
            date_shift_days=date_shift,
        )
        return CheckedConversion(conversion=value, report=report)

    def apply(self, value: object) -> CheckedConversion:
        self.validate(value)
        return self.transform(cast(Conversion, value))


# --------------------------------------------------------------------------
# Stage 4: format output
# --------------------------------------------------------------------------


class FormatStep:
    """``CheckedConversion`` -> multi-line, human-readable string."""

    name = "format"

    def validate(self, value: object) -> None:
        if not isinstance(value, CheckedConversion):
            raise InvariantError(self.name, f"expected CheckedConversion, got {type(value).__name__}")

    def transform(self, value: CheckedConversion) -> str:
        source = value.conversion.original
        target = value.conversion.converted
        report = value.report
        shift = report.date_shift_days
        shift_label = "same day" if shift == 0 else f"{shift:+d} day(s)"
        return (
            f"source: {_zone_label(source):<16} {source.isoformat(sep=' ')}"
            f" [{source.tzname()}, DST: {_dst_flag(report.source_dst)}]\n"
            f"target: {_zone_label(target):<16} {target.isoformat(sep=' ')}"
            f" [{target.tzname()}, DST: {_dst_flag(report.target_dst)}]\n"
            f"offset: {_offset_label(report.source_offset)} -> {_offset_label(report.target_offset)}"
            f" (delta {_offset_label(report.offset_delta)}, {report.direction.value})"
            f" | date shift: {shift_label}"
        )

    def apply(self, value: object) -> str:
        self.validate(value)
        return self.transform(cast(CheckedConversion, value))


# --------------------------------------------------------------------------
# Chaining
# --------------------------------------------------------------------------


class TimestampPipeline:
    """Runs raw inputs one after another through the stage chains.

    ``run`` applies each stage via ``apply`` (validation + computation)
    to the result of the previous stage; the last stage value is the
    format result.
    """

    def __init__(self, stages: Sequence[PipelineStage[Any, Any]]) -> None:
        if not stages:
            raise ValueError("pipeline needs at least one stage")
        self._stages: tuple[PipelineStage[Any, Any], ...] = tuple(stages)

    @classmethod
    def standard(cls, source_key: str, target_key: str) -> TimestampPipeline:
        """Complete chain parse -> convert -> check -> format.

        Both zones are already resolved here (fail fast), so that an
        unknown zone is noticed at build time instead of mid-run.
        """
        source = ZoneResolver.resolve(source_key)
        target = ZoneResolver.resolve(target_key)
        return cls([ParseStep(source), ConvertStep(target), CheckStep(), FormatStep()])

    @property
    def stage_names(self) -> tuple[str, ...]:
        return tuple(stage.name for stage in self._stages)

    def run(self, raw: str) -> str:
        result: Any = raw
        for stage in self._stages:
            result = stage.apply(result)
        return cast(str, result)
