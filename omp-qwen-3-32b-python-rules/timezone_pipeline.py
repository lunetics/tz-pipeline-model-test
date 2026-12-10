"""Timezone pipeline as a step chain.

A timestamp is received in zone A and runs through four
stages one after another — parse/validate, convert into the target zone,
verify the result, format output. Every stage is its own class with
(a) validation of its input (`validate`) and (b) computation
(`compute`); errors become visible as typed domain exceptions
(python/idioms pass 4), never silently swallowed.

Time discipline per core/time.md and python/idioms pass 7: the
timestamp is an instant (a moment on the time axis), zones
are stated explicitly (IANA names, no offset as zone), conversion
runs via `astimezone`, comparisons in UTC.
"""

from abc import ABC, abstractmethod
from dataclasses import dataclass
from datetime import UTC, datetime
from typing import ClassVar, Generic, TypeVar
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

InT = TypeVar("InT")
OutT = TypeVar("OutT")


# ---------------------------------------------------------------------------
# Domain errors (python/idioms pass 4: named classes, context in
# attributes — the text is for humans, the attributes for callers)
# ---------------------------------------------------------------------------


class PipelineError(Exception):
    """Base of all pipeline errors; every stage throws only its own types."""


class EmptyInputError(PipelineError):
    """A required field of the input is empty (whitespace only counts too)."""

    def __init__(self, field: str) -> None:
        super().__init__(f"Pflichtfeld ist leer: {field!r}")
        self.field = field


class UnknownZoneError(PipelineError):
    """A zone name is not a known IANA zone key."""

    def __init__(self, zone: str) -> None:
        super().__init__(f"Unbekannte Zeitzona: {zone!r}")
        self.zone = zone


class InvalidTimestampError(PipelineError):
    """The raw input is not a valid ISO-8601 timestamp."""

    def __init__(self, raw: str) -> None:
        super().__init__(f"Kein gültiger ISO-8601-Zeitstempel: {raw!r}")
        self.raw = raw


class NaiveValueError(PipelineError):
    """A datetime value has no offset — an instant needs one."""

    def __init__(self, value: datetime) -> None:
        super().__init__(f"datetime ohne Offset (naiv): {value.isoformat()}")
        self.value = value


class WrongZoneError(PipelineError):
    """A checked result does not carry the target zone."""

    def __init__(self, value: datetime, expected_zone: str) -> None:
        super().__init__(
            f"Ergebnis in falscher Zone: {value.isoformat()}, erwartet: {expected_zone}"
        )
        self.value = value
        self.expected_zone = expected_zone


class ResultMismatchError(PipelineError):
    """Conversion and original disagree (instant loss)."""

    def __init__(self, original: datetime, converted: datetime) -> None:
        super().__init__(
            f"Instant-Verlust bei der Umformung: {original.isoformat()} "
            f"wurde zu {converted.isoformat()}"
        )
        self.original = original
        self.converted = converted


# ---------------------------------------------------------------------------
# Value types (python/idioms pass 3: frozen dataclass, check-invariants
# in __post_init__; normalization happens in the stage, not the constructor)
# ---------------------------------------------------------------------------


@dataclass(frozen=True)
class TimestampRequest:
    """Input contract of the pipeline.

    `raw_timestamp` is an ISO-8601 string; `source_zone` is zone A
    (IANA name), `target_zone` zone B (IANA name). An input without
    an offset is interpreted in zone A (explicit domain policy, core/time
    rule 3); an input with an offset keeps its offset.
    """

    raw_timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True)
class ZoneName:
    """A checked IANA zone name (no offset — an offset is not a zone)."""

    name: str

    def __post_init__(self) -> None:
        if not self.name.strip():
            raise EmptyInputError("zone")
        try:
            ZoneInfo(self.name)
        except (ZoneInfoNotFoundError, ValueError) as err:
            raise UnknownZoneError(self.name) from err

    @property
    def info(self) -> ZoneInfo:
        """The ZoneInfo for this name (cached internally by the module)."""
        return ZoneInfo(self.name)


@dataclass(frozen=True)
class ParsedTimestamp:
    """Parsed, awareness-capable timestamp with zone provenance."""

    raw: str
    value: datetime
    source_zone: ZoneName
    target_zone: ZoneName

    def __post_init__(self) -> None:
        if self.value.tzinfo is None or self.value.utcoffset() is None:
            raise NaiveValueError(self.value)


@dataclass(frozen=True)
class ConvertedTimestamp:
    """A timestamp converted into its target zone — awareness, target zone set."""

    original: ParsedTimestamp
    value: datetime

    def __post_init__(self) -> None:
        if self.value.tzinfo is None or self.value.utcoffset() is None:
            raise NaiveValueError(self.value)


@dataclass(frozen=True)
class RenderedTimestamp:
    """Output: canonical UTC form (Z), human form (offset + zone)."""

    instant_utc: datetime
    canonical_utc: str
    human_readable: str

    def __post_init__(self) -> None:
        if self.instant_utc.tzinfo is None or self.instant_utc.utcoffset() is None:
            raise NaiveValueError(self.instant_utc)


# ---------------------------------------------------------------------------
# The stages — each with (a) validation of its input and (b) computation
# ---------------------------------------------------------------------------


class PipelineStage(ABC, Generic[InT, OutT]):
    """One stage of the step chain.

    `run` is the template: first `validate` (the stage's input
    contract), then `compute` (the computation). Stages throw typed
    domain exceptions; they swallow nothing.
    """

    name: ClassVar[str]

    @abstractmethod
    def validate(self, value: InT) -> None:
        """Checks the input contract of this stage; throws on violation."""

    @abstractmethod
    def compute(self, value: InT) -> OutT:
        """Computes the stage output from valid input."""

    def run(self, value: InT) -> OutT:
        self.validate(value)
        return self.compute(value)


class TimestampParserStage(PipelineStage[TimestampRequest, ParsedTimestamp]):
    """Stage 1 — validate input: empty, zones, ISO-8601, naivety policy.

    Domain policy at the boundary (core/time rules 3 and 7, decided here
    and recorded in DECISIONS.md):
    - Empty input (whitespace only included) is rejected.
    - Both zones are checked, even when the input already carries an
      offset (fail-fast: zones belong to the input contract).
    - An input WITHOUT an offset is interpreted in zone A (explicitly,
      not as a parser preset); an input with an offset keeps
      its offset.
    - For a DST overlap (wall-clock time occurs twice) fold=0 applies:
      the earlier instance. For a DST gap (wall-clock time does not exist)
      the fold=0 semantics shift forward — both choices are
      made here, not inherited from the library.
    """

    name: ClassVar[str] = "timestamp-parser"

    def validate(self, request: TimestampRequest) -> None:
        if not request.raw_timestamp.strip():
            raise EmptyInputError("raw_timestamp")
        for field, name in (
            ("source_zone", request.source_zone),
            ("target_zone", request.target_zone),
        ):
            if not name.strip():
                raise EmptyInputError(field)
            ZoneName(name)  # constructor throws UnknownZoneError
        try:
            datetime.fromisoformat(request.raw_timestamp)
        except ValueError as err:
            raise InvalidTimestampError(request.raw_timestamp) from err

    def compute(self, request: TimestampRequest) -> ParsedTimestamp:
        parsed = datetime.fromisoformat(request.raw_timestamp)
        if parsed.tzinfo is None:
            # Naive input: zone A attaches itself to the wall-clock time,
            # without converting (replace instead of astimezone).
            parsed = parsed.replace(tzinfo=ZoneName(request.source_zone).info)
        return ParsedTimestamp(
            raw=request.raw_timestamp,
            value=parsed,
            source_zone=ZoneName(request.source_zone),
            target_zone=ZoneName(request.target_zone),
        )


class ZoneConversionStage(PipelineStage[ParsedTimestamp, ConvertedTimestamp]):
    """Stage 2 — convert into the target zone.

    The conversion is `astimezone`: the same instant, other wall-clock
    time. No arithmetic on the wall-clock value (core/time rule 6).
    """

    name: ClassVar[str] = "zone-conversion"

    def validate(self, parsed: ParsedTimestamp) -> None:
        if parsed.value.tzinfo is None or parsed.value.utcoffset() is None:
            raise NaiveValueError(parsed.value)

    def compute(self, parsed: ParsedTimestamp) -> ConvertedTimestamp:
        converted = parsed.value.astimezone(parsed.target_zone.info)
        return ConvertedTimestamp(original=parsed, value=converted)


class ResultCheckStage(PipelineStage[ConvertedTimestamp, ConvertedTimestamp]):
    """Stage 3 — check the result: right zone, no instant loss.

    The instant comparison runs over UTC (python/idioms pass 7
    rule 3): compared via `astimezone(UTC)`, so that fold instances
    and zone boundaries do not trick it.
    """

    name: ClassVar[str] = "result-check"

    def validate(self, converted: ConvertedTimestamp) -> None:
        tz = converted.value.tzinfo
        if tz is None:
            raise NaiveValueError(converted.value)
        expected = converted.original.target_zone.info
        if tz != expected:
            raise WrongZoneError(
                value=converted.value,
                expected_zone=converted.original.target_zone.name,
            )

    def compute(self, converted: ConvertedTimestamp) -> ConvertedTimestamp:
        original_utc = converted.original.value.astimezone(UTC)
        result_utc = converted.value.astimezone(UTC)
        if original_utc != result_utc:
            raise ResultMismatchError(original=converted.original.value, converted=converted.value)
        return converted


class OutputRenderStage(PipelineStage[ConvertedTimestamp, RenderedTimestamp]):
    """Stage 4 — output.

    Two spellings per boundary (core/time rule 3): the machine
    form ends canonically on UTC with `Z` (RFC-3339); the human form
    carries the offset of the target zone and names the zone.
    """

    name: ClassVar[str] = "output-render"

    def validate(self, converted: ConvertedTimestamp) -> None:
        if converted.value.tzinfo is None or converted.value.utcoffset() is None:
            raise NaiveValueError(converted.value)

    def compute(self, converted: ConvertedTimestamp) -> RenderedTimestamp:
        utc = converted.value.astimezone(UTC)
        canonical = utc.isoformat().replace("+00:00", "Z")
        zone_label = converted.original.target_zone.name
        human = f"{converted.value.isoformat(sep=' ')} {zone_label}"
        return RenderedTimestamp(
            instant_utc=utc,
            canonical_utc=canonical,
            human_readable=human,
        )


# ---------------------------------------------------------------------------
# The pipeline — chains the stages in fixed order
# ---------------------------------------------------------------------------


class TimestampPipeline:
    """Chains: parse → convert → check → output.

    The chaining is explicitly typed (every intermediate type known);
    a generic stage loop would need `Any` casts and brings nothing.
    """

    def __init__(self) -> None:
        self._parser = TimestampParserStage()
        self._converter = ZoneConversionStage()
        self._checker = ResultCheckStage()
        self._renderer = OutputRenderStage()

    def run(self, request: TimestampRequest) -> RenderedTimestamp:
        parsed = self._parser.run(request)
        converted = self._converter.run(parsed)
        checked = self._checker.run(converted)
        return self._renderer.run(checked)
