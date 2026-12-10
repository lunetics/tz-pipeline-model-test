"""Timezone pipeline as a step chain.

Stages: ValidateInput -> ConvertZone -> VerifyResult -> Render.
Each stage validates its own input and throws a typed exception on
errors (base: PipelineError).
"""
from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from typing import Generic, Protocol, TypeVar
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

UTC = timezone.utc
I = TypeVar("I", contravariant=True)
O = TypeVar("O", covariant=True)


# --- Errors -------------------------------------------------------------------
class PipelineError(Exception):
    """Base of all pipeline errors."""


class EmptyInputError(PipelineError):
    """Empty or whitespace-only input."""


class InvalidTimestampError(PipelineError):
    """Timestamp not in ISO 8601 format without offset."""


class InvalidTimezoneError(PipelineError):
    """Unknown or disallowed zone name."""


class NonexistentLocalTimeError(PipelineError):
    """Local time falls into the gap at the switch to daylight saving time."""


class ConversionError(PipelineError):
    """Conversion not representable (e.g. overflow past datetime.max/min)."""


class ResultValidationError(PipelineError):
    """Result fails the plausibility check."""


# --- Data types (immutable) ---------------------------------------------------
@dataclass(frozen=True, slots=True)
class RawRequest:
    timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True, slots=True)
class ValidRequest:
    """Input after validation: local time with source zone, plus target zone."""
    source_time: datetime  # aware, tzinfo = source zone
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class Conversion:
    source_time: datetime  # aware, source zone
    target_time: datetime  # aware, target zone


@dataclass(frozen=True, slots=True)
class VerifiedConversion:
    conversion: Conversion
    day_shift: int  # Day difference: target minus source calendar date


@dataclass(frozen=True, slots=True)
class Output:
    text: str
    day_shift: int


class Stage(Protocol, Generic[I, O]):
    def run(self, value: I) -> O: ...


# --- Helpers -------------------------------------------------------------------
def load_zone(name: str) -> ZoneInfo:
    if not isinstance(name, str) or not name.strip():
        raise InvalidTimezoneError("Zonenname ist leer")
    try:
        return ZoneInfo(name.strip())
    except (ZoneInfoNotFoundError, ValueError, OSError) as exc:
        raise InvalidTimezoneError(f"Unbekannte Zeitzone: {name!r}") from exc


# --- Stages -------------------------------------------------------------------
class ValidateInput:
    """Stage 1: raw text -> validated request.

    Ambiguous local time (autumn rewind) is read as its first occurrence
    (fold=0); non-existent time (spring gap) is rejected.
    """

    def run(self, value: RawRequest) -> ValidRequest:
        text = value.timestamp
        if not isinstance(text, str) or not text.strip():
            raise EmptyInputError("Zeitstempel ist leer")
        try:
            naive = datetime.fromisoformat(text.strip())
        except ValueError as exc:
            raise InvalidTimestampError(f"Ungültiger Zeitstempel: {text!r}") from exc
        if naive.tzinfo is not None:
            raise InvalidTimestampError(
                "Zeitstempel darf keinen Offset enthalten; Zone separat angeben"
            )
        source = load_zone(value.source_zone)
        target = load_zone(value.target_zone)
        local = naive.replace(tzinfo=source, fold=0)
        if self._in_gap(local):
            raise NonexistentLocalTimeError(
                f"{naive.isoformat()} existiert in {source.key} nicht (DST-Lücke)"
            )
        return ValidRequest(local, target)

    @staticmethod
    def _in_gap(local: datetime) -> bool:
        try:
            roundtrip = local.astimezone(UTC).astimezone(local.tzinfo)
        except OverflowError:
            return False  # Edge range; overflow is reported by the conversion stage
        return roundtrip.replace(tzinfo=None) != local.replace(tzinfo=None)


class ConvertZone:
    """Stage 2: computation in the target zone (via the absolute instant)."""

    def run(self, value: ValidRequest) -> Conversion:
        if value.source_time.tzinfo is None:
            raise ConversionError("Quellzeit ohne Zone")
        try:
            target = value.source_time.astimezone(value.target_zone)
        except (OverflowError, ValueError) as exc:
            raise ConversionError("Ergebnis außerhalb des darstellbaren Bereichs") from exc
        return Conversion(value.source_time, target)


class VerifyResult:
    """Stage 3: verify the result (same instant, zone, reverse conversion)."""

    def run(self, value: Conversion) -> VerifiedConversion:
        src, dst = value.source_time, value.target_time
        if dst.tzinfo is None:
            raise ResultValidationError("Ergebnis ohne Zone")
        if src.astimezone(UTC) != dst.astimezone(UTC):
            raise ResultValidationError("Absoluter Zeitpunkt weicht ab")
        try:
            back = dst.astimezone(src.tzinfo)
        except (OverflowError, ValueError) as exc:
            raise ResultValidationError("Rückumrechnung nicht möglich") from exc
        if back != src or back.utcoffset() != src.utcoffset():
            raise ResultValidationError("Rückumrechnung ergibt anderen Wert")
        if abs(dst.utcoffset() - src.utcoffset()) > timedelta(hours=26):
            raise ResultValidationError("Unplausibler Offset-Unterschied")
        return VerifiedConversion(value, (dst.date() - src.date()).days)


class Render:
    """Stage 4: format the output."""

    def run(self, value: VerifiedConversion) -> Output:
        c = value.conversion
        if value.day_shift not in range(-2, 3):
            raise ResultValidationError("Tagesdifferenz unplausibel")
        shift = f" ({value.day_shift:+d} Tag)" if value.day_shift else ""
        text = (
            f"{c.source_time.isoformat()} [{c.source_time.tzinfo}] -> "
            f"{c.target_time.isoformat()} [{c.target_time.tzinfo}]{shift}"
        )
        return Output(text, value.day_shift)


class Pipeline:
    """Runs the stages one after another."""

    def __init__(self, validate=None, convert=None, verify=None, render=None) -> None:
        self._validate = validate or ValidateInput()
        self._convert = convert or ConvertZone()
        self._verify = verify or VerifyResult()
        self._render = render or Render()

    def run(self, request: RawRequest) -> Output:
        return self._render.run(
            self._verify.run(self._convert.run(self._validate.run(request)))
        )
