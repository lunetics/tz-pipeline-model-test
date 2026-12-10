"""Vier typisierte Schritte für die Umrechnung eines Zeitpunkts."""

from dataclasses import dataclass
from datetime import UTC, datetime
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError


class PipelineError(ValueError):
    """Ein Vertragsfehler mit auswertbarem Feld und Wert."""

    def __init__(self, field: str, value: object, message: str) -> None:
        super().__init__(message)
        self.field = field
        self.value = value


class InvalidInputError(PipelineError):
    """Ein Pflichtwert fehlt oder der Zeitstempel ist ungültig."""


class InvalidTimeZoneError(PipelineError):
    """Die angegebene IANA-Zone kann nicht geladen werden."""


class NonexistentLocalTimeError(PipelineError):
    """Die Quellzeit liegt in einer Lücke der lokalen Uhr."""


class AmbiguousLocalTimeError(PipelineError):
    """Die Quellzeit bezeichnet zwei verschiedene Zeitpunkte."""


class ConversionError(PipelineError):
    """Die Umrechnung kann mit der übergebenen Eingabe nicht erfolgen."""


class ResultValidationError(PipelineError):
    """Das Ergebnis verletzt den Vertrag über Zeitpunkt oder Zielzone."""


class OutputValidationError(PipelineError):
    """Die Ausgabe benötigt eine Ortszeit mit benannter Zone."""


@dataclass(frozen=True)
class ConversionRequest:
    timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True)
class ConversionInput:
    instant: datetime
    target_zone: ZoneInfo


@dataclass(frozen=True)
class ConversionResult:
    instant: datetime
    target_zone: ZoneInfo
    local_time: datetime


class ParseInput:
    @staticmethod
    def run(request: ConversionRequest) -> ConversionInput:
        timestamp = _required_text("timestamp", request.timestamp)
        source_zone = _load_zone("source_zone", request.source_zone)
        target_zone = _load_zone("target_zone", request.target_zone)
        local_time = _parse_local_time(timestamp)
        return ConversionInput(_resolve_instant(local_time, source_zone), target_zone)


class ConvertTime:
    @staticmethod
    def run(source: ConversionInput) -> ConversionResult:
        if source.instant.tzinfo is not UTC:
            raise ConversionError("instant", source.instant, "UTC-Zeitpunkt erwartet.")
        if not isinstance(source.target_zone, ZoneInfo) or not source.target_zone.key:
            raise ConversionError(
                "target_zone", source.target_zone, "Benannte IANA-Zielzone erwartet."
            )
        try:
            local_time = source.instant.astimezone(source.target_zone)
        except OverflowError as error:
            raise ConversionError(
                "instant",
                source.instant,
                "Die Zielzeit liegt außerhalb des Wertebereichs.",
            ) from error
        return ConversionResult(source.instant, source.target_zone, local_time)


class VerifyResult:
    @staticmethod
    def run(result: ConversionResult) -> datetime:
        if result.instant.tzinfo is not UTC:
            raise ResultValidationError(
                "instant",
                result.instant,
                "UTC-Zeitpunkt für die Ergebnisprüfung erwartet.",
            )
        local_time = result.local_time
        zone = local_time.tzinfo
        if (
            not isinstance(zone, ZoneInfo)
            or not zone.key
            or zone is not result.target_zone
        ):
            raise ResultValidationError(
                "local_time",
                local_time,
                "Das Ergebnis trägt nicht die erwartete Zielzone.",
            )
        try:
            round_trip = local_time.astimezone(UTC)
            expected_local = round_trip.astimezone(zone)
        except OverflowError as error:
            raise ResultValidationError(
                "local_time",
                local_time,
                "Das Ergebnis liegt außerhalb des UTC-Wertebereichs.",
            ) from error
        if round_trip != result.instant:
            raise ResultValidationError(
                "local_time", local_time, "Die Umrechnung hat den Zeitpunkt verändert."
            )
        if local_time.isoformat() != expected_local.isoformat() or (
            local_time.fold != expected_local.fold
        ):
            raise ResultValidationError(
                "local_time",
                local_time,
                "Die Zielzeit ist in ihrer IANA-Zone ungültig.",
            )
        return local_time


class FormatOutput:
    @staticmethod
    def run(local_time: datetime) -> str:
        zone = local_time.tzinfo
        if (
            not isinstance(zone, ZoneInfo)
            or not zone.key
            or local_time.utcoffset() is None
        ):
            raise OutputValidationError(
                "local_time",
                local_time,
                "Die Ausgabe benötigt IANA-Zone und UTC-Offset.",
            )
        return f"{local_time.isoformat()} [{zone.key}]"


def convert_timestamp(request: ConversionRequest) -> str:
    source = ParseInput.run(request)
    converted = ConvertTime.run(source)
    verified = VerifyResult.run(converted)
    return FormatOutput.run(verified)


def _required_text(field: str, value: str) -> str:
    if not isinstance(value, str) or not value.strip():
        raise InvalidInputError(field, value, f"{field} benötigt eine Texteingabe.")
    return value.strip()


def _load_zone(field: str, raw: str) -> ZoneInfo:
    key = _required_text(field, raw)
    try:
        return ZoneInfo(key)
    except (ValueError, ZoneInfoNotFoundError) as error:
        raise InvalidTimeZoneError(
            field, key, f"IANA-Zeitzone für {field} nicht verfügbar: {key!r}."
        ) from error


def _parse_local_time(timestamp: str) -> datetime:
    message = "Erwartet wird YYYY-MM-DDTHH:MM[:SS[.ffffff]] ohne UTC-Offset."
    try:
        parsed = datetime.fromisoformat(timestamp)
    except ValueError as error:
        raise InvalidInputError("timestamp", timestamp, message) from error
    if parsed.tzinfo is not None or timestamp not in (
        parsed.isoformat(timespec="minutes"),
        parsed.isoformat(timespec="seconds"),
        parsed.isoformat(timespec="microseconds"),
    ):
        raise InvalidInputError("timestamp", timestamp, message)
    return parsed


def _resolve_instant(local_time: datetime, source_zone: ZoneInfo) -> datetime:
    instants: set[datetime] = set()
    try:
        for fold in (0, 1):
            candidate = local_time.replace(tzinfo=source_zone, fold=fold)
            instant = candidate.astimezone(UTC)
            # Nur Uhrzeiten, die beim Rückweg erhalten bleiben, existieren in der Zone.
            if instant.astimezone(source_zone).isoformat() == candidate.isoformat():
                instants.add(instant)
    except OverflowError as error:
        raise InvalidInputError(
            "timestamp",
            local_time,
            "Die Quellzeit liegt außerhalb des UTC-Wertebereichs.",
        ) from error
    if not instants:
        raise NonexistentLocalTimeError(
            "timestamp",
            local_time,
            f"{local_time.isoformat()} existiert in {source_zone.key} nicht.",
        )
    if len(instants) > 1:
        raise AmbiguousLocalTimeError(
            "timestamp",
            local_time,
            f"{local_time.isoformat()} ist in {source_zone.key} doppeldeutig.",
        )
    return instants.pop()
