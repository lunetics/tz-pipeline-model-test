"""Validierte Verarbeitung lokaler Zeitstempel durch vier unabhängige Stufen."""

from dataclasses import dataclass
from datetime import datetime, timezone
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError


class PipelineError(ValueError):
    """Ungültige Eingabe oder ungültiges Zwischenergebnis der Pipeline."""


class InputError(PipelineError):
    """Ein Eingabefeld ist ungültig."""


class TimeZoneError(InputError):
    """Eine Zeitzone ist unbekannt oder ungültig."""


class LocalTimeError(InputError):
    """Eine Ortszeit ist nicht eindeutig oder existiert nicht."""


class ConversionError(PipelineError):
    """Eine Umrechnung oder deren Ergebnis ist ungültig."""


@dataclass(frozen=True)
class Request:
    timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True)
class ValidatedInput:
    source: datetime
    target_zone: ZoneInfo


@dataclass(frozen=True)
class ConvertedTime:
    source: datetime
    target: datetime
    target_zone: ZoneInfo


@dataclass(frozen=True)
class CheckedTime:
    target: datetime
    target_zone: ZoneInfo


def _zone(name: str) -> ZoneInfo:
    if not isinstance(name, str) or not name.strip():
        raise TimeZoneError("Zeitzonenname darf nicht leer sein")
    try:
        return ZoneInfo(name.strip())
    except (ZoneInfoNotFoundError, ValueError) as exc:
        raise TimeZoneError(f"Ungültige oder unbekannte Zeitzone: {name!r}") from exc


def _aware(value: object) -> bool:
    return isinstance(value, datetime) and value.tzinfo is not None and value.utcoffset() is not None


class ValidateInput:
    def run(self, request: Request) -> ValidatedInput:
        if not isinstance(request, Request):
            raise InputError("Request erwartet")
        if not isinstance(request.timestamp, str) or not request.timestamp.strip():
            raise InputError("Zeitstempel darf nicht leer sein")
        source_zone = _zone(request.source_zone)
        target_zone = _zone(request.target_zone)
        try:
            local = datetime.fromisoformat(request.timestamp.strip())
        except ValueError as exc:
            raise InputError("Zeitstempel muss ein ISO-8601-Datum mit Uhrzeit sein") from exc
        if 'T' not in request.timestamp and ' ' not in request.timestamp.strip():
            raise InputError("Zeitstempel muss eine Uhrzeit enthalten")
        if local.tzinfo is not None:
            raise InputError("Zeitstempel darf keinen UTC-Offset enthalten")

        # UTC-Rundreise erkennt Lücken; unterschiedliche gültige Offsets erkennen Folds.
        valid: dict[object, datetime] = {}
        try:
            for fold in (0, 1):
                candidate = local.replace(tzinfo=source_zone, fold=fold)
                roundtrip = candidate.astimezone(timezone.utc).astimezone(source_zone)
                if roundtrip.replace(tzinfo=None) == local:
                    valid[candidate.utcoffset()] = candidate
        except (OverflowError, ValueError) as exc:
            raise InputError("Zeitstempel liegt außerhalb des umrechenbaren Bereichs") from exc
        if not valid:
            raise LocalTimeError("Ortszeit existiert wegen eines Zeitzonenübergangs nicht")
        if len(valid) > 1:
            raise LocalTimeError("Ortszeit ist wegen eines Zeitzonenübergangs mehrdeutig")
        return ValidatedInput(next(iter(valid.values())), target_zone)


class ConvertZone:
    def run(self, value: ValidatedInput) -> ConvertedTime:
        if not isinstance(value, ValidatedInput) or not _aware(value.source) or not isinstance(value.target_zone, ZoneInfo):
            raise ConversionError("Umrechnung benötigt eine zonenbewusste Zeit und eine Zielzone")
        try:
            target = value.source.astimezone(value.target_zone)
        except (OverflowError, ValueError) as exc:
            raise ConversionError("Zeitpunkt liegt außerhalb des umrechenbaren Bereichs") from exc
        return ConvertedTime(value.source, target, value.target_zone)


class CheckResult:
    def run(self, value: ConvertedTime) -> CheckedTime:
        if not isinstance(value, ConvertedTime) or not _aware(value.source) or not _aware(value.target) or not isinstance(value.target_zone, ZoneInfo):
            raise ConversionError("Prüfung benötigt gültige zonenbewusste Zeitpunkte und Zielzone")
        try:
            if value.target.tzinfo != value.target_zone or value.source.astimezone(timezone.utc) != value.target.astimezone(timezone.utc):
                raise ConversionError("Ergebnis hat eine falsche Zone oder einen anderen Zeitpunkt")
        except (OverflowError, ValueError) as exc:
            if isinstance(exc, ConversionError):
                raise
            raise ConversionError("Ergebnis liegt außerhalb des prüfbaren Bereichs") from exc
        return CheckedTime(value.target, value.target_zone)


class FormatOutput:
    def run(self, value: CheckedTime) -> str:
        if not isinstance(value, CheckedTime) or not _aware(value.target) or not isinstance(value.target_zone, ZoneInfo) or value.target.tzinfo != value.target_zone:
            raise ConversionError("Ausgabe benötigt ein geprüftes Ergebnis mit Zielzone")
        return f"{value.target.isoformat()} [{value.target_zone.key}]"


def convert(request: Request) -> str:
    """Führt die Stufen in ihrer festgelegten Reihenfolge aus."""
    validated = ValidateInput().run(request)
    converted = ConvertZone().run(validated)
    checked = CheckResult().run(converted)
    return FormatOutput().run(checked)
