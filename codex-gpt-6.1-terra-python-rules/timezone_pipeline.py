"""Zeitzonen-Pipeline mit expliziter Prüfung lokaler Uhrzeiten."""

from dataclasses import dataclass
from datetime import datetime, timezone
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError


class PipelineError(ValueError):
    """Ungültige Eingabe oder ungültiges Zwischenergebnis."""


class InputError(PipelineError):
    """Die Eingabe bezeichnet keinen eindeutigen Zeitpunkt."""


class ConversionError(PipelineError):
    """Der Zeitpunkt kann nicht umgerechnet werden."""


class VerificationError(PipelineError):
    """Das Ergebnis verletzt den Vertrag der Pipeline."""


@dataclass(frozen=True)
class Request:
    timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True)
class ValidatedInput:
    source: datetime
    target: ZoneInfo


@dataclass(frozen=True)
class ConvertedTime:
    source: datetime
    target: datetime
    target_zone: ZoneInfo


@dataclass(frozen=True)
class VerifiedTime:
    value: datetime
    zone: ZoneInfo


def _zone(name: str) -> ZoneInfo:
    if not isinstance(name, str) or not name.strip():
        raise InputError("Zeitzonenname darf nicht leer sein.")
    try:
        return ZoneInfo(name)
    except (ZoneInfoNotFoundError, ValueError) as error:
        raise InputError(f"Ungültige oder unbekannte Zeitzone: {name!r}") from error


def _aware(value: object) -> bool:
    return isinstance(value, datetime) and value.tzinfo is not None and value.utcoffset() is not None


class ValidateInput:
    def apply(self, request: Request) -> ValidatedInput:
        if not isinstance(request, Request):
            raise InputError("Eine Request-Eingabe ist erforderlich.")
        if not isinstance(request.timestamp, str) or not request.timestamp.strip():
            raise InputError("Zeitstempel darf nicht leer sein.")
        source_zone = _zone(request.source_zone)
        target_zone = _zone(request.target_zone)
        try:
            local = datetime.fromisoformat(request.timestamp)
        except ValueError as error:
            raise InputError("Zeitstempel muss ein gültiges ISO-8601-Datum mit Uhrzeit sein.") from error
        if 'T' not in request.timestamp and ' ' not in request.timestamp:
            raise InputError("Der Zeitstempel muss eine Uhrzeit enthalten.")
        if local.tzinfo is not None:
            raise InputError("Zeitstempel muss ohne Offset eingegeben werden; die Quellzone ist separat anzugeben.")
        # Ein UTC-Rundlauf erkennt sowohl fehlende als auch doppelte lokale Zeiten.
        candidates: set[datetime] = set()
        try:
            for fold in (0, 1):
                candidate = local.replace(tzinfo=source_zone, fold=fold)
                instant = candidate.astimezone(timezone.utc)
                if instant.astimezone(source_zone).replace(tzinfo=None) == local:
                    candidates.add(instant)
        except (OverflowError, ValueError) as error:
            raise InputError("Zeitstempel liegt außerhalb des unterstützten Bereichs.") from error
        if not candidates:
            raise InputError("Lokale Uhrzeit existiert wegen einer Zeitumstellung nicht.")
        if len(candidates) != 1:
            raise InputError("Lokale Uhrzeit ist wegen einer Zeitumstellung mehrdeutig.")
        return ValidatedInput(next(iter(candidates)).astimezone(source_zone), target_zone)


class ConvertTime:
    def apply(self, value: ValidatedInput) -> ConvertedTime:
        if not isinstance(value, ValidatedInput) or not _aware(value.source) or not isinstance(value.target, ZoneInfo):
            raise ConversionError("Umrechnung benötigt einen zonierten Zeitpunkt und eine Zielzone.")
        try:
            target = value.source.astimezone(value.target)
        except (OverflowError, ValueError) as error:
            raise ConversionError("Zeitpunkt liegt außerhalb des unterstützten Bereichs.") from error
        return ConvertedTime(value.source, target, value.target)


class VerifyResult:
    def apply(self, value: ConvertedTime) -> VerifiedTime:
        if not isinstance(value, ConvertedTime) or not _aware(value.source) or not _aware(value.target):
            raise VerificationError("Ergebnis benötigt zwei zonierte Zeitpunkte.")
        if not isinstance(value.target_zone, ZoneInfo) or value.target.tzinfo != value.target_zone:
            raise VerificationError("Ergebnis trägt nicht die gewünschte Zielzone.")
        try:
            source_instant = value.source.astimezone(timezone.utc)
            target_instant = value.target.astimezone(timezone.utc)
        except (OverflowError, ValueError) as error:
            raise VerificationError("Ergebnis liegt außerhalb des unterstützten Bereichs.") from error
        if source_instant != target_instant:
            raise VerificationError("Umrechnung hat den Zeitpunkt verändert.")
        return VerifiedTime(value.target, value.target_zone)


class FormatOutput:
    def apply(self, value: VerifiedTime) -> str:
        if not isinstance(value, VerifiedTime) or not _aware(value.value):
            raise VerificationError("Ausgabe benötigt einen geprüften, zonierten Zeitpunkt.")
        if not isinstance(value.zone, ZoneInfo) or value.value.tzinfo != value.zone:
            raise VerificationError("Ausgabe und Zielzone stimmen nicht überein.")
        return f"{value.value.isoformat()} [{value.zone.key}]"


def convert(request: Request) -> str:
    validated = ValidateInput().apply(request)
    converted = ConvertTime().apply(validated)
    verified = VerifyResult().apply(converted)
    return FormatOutput().apply(verified)
