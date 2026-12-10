"""Die fünf Pipeline-Stufen. Jede Stufe: eigene Klasse, `validate_input` + `compute`."""

from __future__ import annotations

import re
from abc import ABC, abstractmethod
from datetime import UTC, datetime, timedelta, timezone
from typing import ClassVar, Generic, TypeVar
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

from tzpipeline.errors import (
    AmbiguousLocalTimeError,
    EmptyInputError,
    InvalidTimestampError,
    InvalidTimeZoneError,
    NonexistentLocalTimeError,
    OffsetZoneMismatchError,
    ResultValidationError,
    StageInputError,
    TimestampRangeError,
)
from tzpipeline.models import (
    ConversionRequest,
    ConversionResult,
    ConvertedTime,
    GapPolicy,
    OverlapPolicy,
    ResolvedInstant,
    ValidatedInput,
)

# Eigenbau mit Grund (core/design Gebot 3): `fromisoformat` nimmt auch reine Daten
# und Wochenformen an und liest ab Python 3.14 `24:00` als Mitternacht des Folgetags;
# der Vertrag verlangt Datum UND Uhrzeit 00-23.
_TIMESTAMP_SHAPE = re.compile(
    r"\d{4}-\d{2}-\d{2}[T ](?:[01]\d|2[0-3]):\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})?"
)


In = TypeVar("In", contravariant=True)
Out = TypeVar("Out", covariant=True)


class Stage(ABC, Generic[In, Out]):
    """Eine Stufe: Eingabe prüfen, dann berechnen. Der Aufruf erzwingt die Reihenfolge."""

    name: ClassVar[str]

    def __call__(self, value: In) -> Out:
        self.validate_input(value)
        return self.compute(value)

    @abstractmethod
    def validate_input(self, value: In) -> None:
        """Wirft einen `PipelineError`, wenn die Eingabe den Vertrag der Stufe verletzt."""

    @abstractmethod
    def compute(self, value: In) -> Out:
        """Reine Berechnung auf geprüfter Eingabe."""


def _load_zone(stage: str, field: str, key: str) -> ZoneInfo:
    if not key.strip():
        raise EmptyInputError(stage, field, key, "Zonenname fehlt")
    try:
        return ZoneInfo(key)
    except (ZoneInfoNotFoundError, ValueError, OSError) as err:
        # ValueError: unzulässiger Schlüssel (z. B. absoluter Pfad); OSError: Verzeichnisname.
        raise InvalidTimeZoneError(stage, field, key, "unbekannte IANA-Zone") from err


class InputValidationStage(Stage[ConversionRequest, ValidatedInput]):
    """Stufe 1: Rohstrings -> geprüfte Werte (Parse an der Grenze, core/design Gebot 4)."""

    name = "validate-input"

    def validate_input(self, value: ConversionRequest) -> None:
        for field, text in (
            ("timestamp", value.timestamp),
            ("source_zone", value.source_zone),
            ("target_zone", value.target_zone),
        ):
            if not text.strip():
                raise EmptyInputError(self.name, field, text, "darf nicht leer sein")
        if _TIMESTAMP_SHAPE.fullmatch(value.timestamp) is None:
            raise InvalidTimestampError(
                self.name, "timestamp", value.timestamp,
                "erwartet YYYY-MM-DD[T| ]HH:MM[:SS[.ffffff]] mit optionalem Z oder ±HH:MM",
            )

    def compute(self, value: ConversionRequest) -> ValidatedInput:
        try:
            parsed = datetime.fromisoformat(value.timestamp)
        except ValueError as err:  # z. B. Monat 13, 30. Februar
            raise InvalidTimestampError(
                self.name, "timestamp", value.timestamp, "kein gültiger Kalenderwert"
            ) from err
        offset = parsed.utcoffset()
        return ValidatedInput(
            wall_time=parsed.replace(tzinfo=None),
            offset=offset,
            source_zone=_load_zone(self.name, "source_zone", value.source_zone),
            target_zone=_load_zone(self.name, "target_zone", value.target_zone),
            gap_policy=value.gap_policy,
            overlap_policy=value.overlap_policy,
        )


class SourceResolutionStage(Stage[ValidatedInput, ResolvedInstant]):
    """Stufe 2: wall-clock time (+ Zone) -> instant in UTC. Gap und Overlap werden hier
    ausdrücklich entschieden (core/time Gebot 7), nie von der Bibliotheksvoreinstellung."""

    name = "resolve-source"

    def validate_input(self, value: ValidatedInput) -> None:
        if value.wall_time.tzinfo is not None:
            raise StageInputError(self.name, "wall_time", value.wall_time, "muss naiv sein")

    def compute(self, value: ValidatedInput) -> ResolvedInstant:
        if value.offset is not None:
            instant = self._from_offset(value)
        else:
            instant = self._from_wall_clock(value)
        return ResolvedInstant(
            instant=instant,
            source_local=instant.astimezone(value.source_zone),
            target_zone=value.target_zone,
        )

    def _from_offset(self, value: ValidatedInput) -> datetime:
        assert value.offset is not None  # nur für mypy; Aufrufer prüft  # noqa: S101
        instant = value.wall_time.replace(tzinfo=timezone(value.offset)).astimezone(UTC)
        zone_offset = instant.astimezone(value.source_zone).utcoffset()
        if zone_offset != value.offset:
            raise OffsetZoneMismatchError(
                self.name, "timestamp", value.offset,
                f"Offset passt nicht zu {value.source_zone.key} (dort {zone_offset})",
            )
        return instant

    def _from_wall_clock(self, value: ValidatedInput) -> datetime:
        zone = value.source_zone
        first = value.wall_time.replace(tzinfo=zone, fold=0)
        second = value.wall_time.replace(tzinfo=zone, fold=1)
        offset_first, offset_second = first.utcoffset(), second.utcoffset()
        if offset_first == offset_second:
            return first.astimezone(UTC)
        if offset_first is not None and offset_second is not None and offset_first > offset_second:
            return self._resolve_overlap(value, first, second)
        return self._resolve_gap(value, first)

    def _resolve_overlap(
        self, value: ValidatedInput, first: datetime, second: datetime
    ) -> datetime:
        match value.overlap_policy:
            case OverlapPolicy.REJECT:
                raise AmbiguousLocalTimeError(
                    self.name, "timestamp", value.wall_time,
                    f"in {value.source_zone.key} doppelt vorhanden (DST overlap)",
                )
            case OverlapPolicy.EARLIEST:
                return first.astimezone(UTC)
            case OverlapPolicy.LATEST:
                return second.astimezone(UTC)

    def _resolve_gap(self, value: ValidatedInput, first: datetime) -> datetime:
        match value.gap_policy:
            case GapPolicy.REJECT:
                raise NonexistentLocalTimeError(
                    self.name, "timestamp", value.wall_time,
                    f"in {value.source_zone.key} nicht vorhanden (DST gap)",
                )
            case GapPolicy.SHIFT_FORWARD:
                # fold=0 nutzt den Offset VOR der Umstellung; der instant landet
                # dadurch um die Lückenlänge später auf der Wanduhr.
                return first.astimezone(UTC)


class ZoneConversionStage(Stage[ResolvedInstant, ConvertedTime]):
    """Stufe 3: instant -> wall-clock time der Zielzone."""

    name = "convert"

    def validate_input(self, value: ResolvedInstant) -> None:
        if value.instant.utcoffset() != timedelta(0) or value.instant.tzinfo is not UTC:
            raise StageInputError(self.name, "instant", value.instant, "muss aware UTC sein")

    def compute(self, value: ResolvedInstant) -> ConvertedTime:
        try:
            target = value.instant.astimezone(value.target_zone)
        except OverflowError as err:  # z. B. 0001-01-01 00:00Z in einer Zone westlich von UTC
            raise TimestampRangeError(
                self.name, "instant", value.instant, "Ergebnis außerhalb des datetime-Bereichs"
            ) from err
        return ConvertedTime(instant=value.instant, source_local=value.source_local, target_local=target)


class ResultVerificationStage(Stage[ConvertedTime, ConvertedTime]):
    """Stufe 4: Gegenprobe. Gleicher Moment, Zielzone trägt den richtigen Offset."""

    name = "verify-result"

    def validate_input(self, value: ConvertedTime) -> None:
        for field, moment in (("target_local", value.target_local), ("source_local", value.source_local)):
            if moment.tzinfo is None or moment.utcoffset() is None:
                raise StageInputError(self.name, field, moment, "muss aware sein")

    def compute(self, value: ConvertedTime) -> ConvertedTime:
        # Vergleich in UTC, nie zonengleich (python/idioms Durchgang 7 Gebot 3).
        if value.target_local.astimezone(UTC) != value.instant:
            raise ResultValidationError(
                self.name, "target_local", value.target_local, "entspricht nicht dem instant"
            )
        if value.source_local.astimezone(UTC) != value.instant:
            raise ResultValidationError(
                self.name, "source_local", value.source_local, "entspricht nicht dem instant"
            )
        zone = value.target_local.tzinfo
        if not isinstance(zone, ZoneInfo) or value.target_local.utcoffset() != value.instant.astimezone(zone).utcoffset():
            raise ResultValidationError(
                self.name, "target_local", value.target_local, "Offset passt nicht zur Zielzone"
            )
        return value


class OutputFormattingStage(Stage[ConvertedTime, ConversionResult]):
    """Stufe 5: Ausgabe. Maschinell UTC mit `Z`; menschlich Offset der Zielzone + Zonenname."""

    name = "format-output"

    def validate_input(self, value: ConvertedTime) -> None:
        if not isinstance(value.target_local.tzinfo, ZoneInfo):
            raise StageInputError(self.name, "target_local", value.target_local, "Zone fehlt")

    def compute(self, value: ConvertedTime) -> ConversionResult:
        zone = value.target_local.tzinfo
        assert isinstance(zone, ZoneInfo)  # durch validate_input gesichert; für mypy  # noqa: S101
        offset = value.target_local.utcoffset()
        assert offset is not None  # noqa: S101
        return ConversionResult(
            instant_utc=value.instant.isoformat(timespec="seconds").replace("+00:00", "Z"),
            source_local=value.source_local.isoformat(),
            target_local=value.target_local.isoformat(),
            target_zone=zone.key,
            target_offset_seconds=int(offset.total_seconds()),
            date_shift_days=(value.target_local.date() - value.source_local.date()).days,
        )
