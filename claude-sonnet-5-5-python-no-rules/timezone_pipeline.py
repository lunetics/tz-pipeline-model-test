"""Zeitzonen-Pipeline als Schritt-Kette.

Stufen: ValidateInput -> ConvertZone -> VerifyResult -> Render.
Jede Stufe validiert ihre Eingabe selbst und wirft bei Fehlern eine
typisierte Exception (Basis: PipelineError).
"""
from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from typing import Generic, Protocol, TypeVar
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

UTC = timezone.utc
I = TypeVar("I", contravariant=True)
O = TypeVar("O", covariant=True)


# --- Fehler -----------------------------------------------------------------
class PipelineError(Exception):
    """Basis aller Pipeline-Fehler."""


class EmptyInputError(PipelineError):
    """Leere oder nur aus Leerraum bestehende Eingabe."""


class InvalidTimestampError(PipelineError):
    """Zeitstempel nicht im Format ISO 8601 ohne Offset."""


class InvalidTimezoneError(PipelineError):
    """Unbekannter oder unzulässiger Zonenname."""


class NonexistentLocalTimeError(PipelineError):
    """Lokale Zeit fällt in die Lücke beim Übergang auf Sommerzeit."""


class ConversionError(PipelineError):
    """Umrechnung nicht darstellbar (z. B. Überlauf über datetime.max/min)."""


class ResultValidationError(PipelineError):
    """Ergebnis besteht die Plausibilitätsprüfung nicht."""


# --- Datentypen (unveränderlich) ---------------------------------------------
@dataclass(frozen=True, slots=True)
class RawRequest:
    timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True, slots=True)
class ValidRequest:
    """Eingabe nach Validierung: lokale Zeit mit Quellzone, plus Zielzone."""
    source_time: datetime  # aware, tzinfo = Quellzone
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class Conversion:
    source_time: datetime  # aware, Quellzone
    target_time: datetime  # aware, Zielzone


@dataclass(frozen=True, slots=True)
class VerifiedConversion:
    conversion: Conversion
    day_shift: int  # Tagesdifferenz Ziel- minus Quell-Kalenderdatum


@dataclass(frozen=True, slots=True)
class Output:
    text: str
    day_shift: int


class Stage(Protocol, Generic[I, O]):
    def run(self, value: I) -> O: ...


# --- Hilfsfunktionen -----------------------------------------------------------
def load_zone(name: str) -> ZoneInfo:
    if not isinstance(name, str) or not name.strip():
        raise InvalidTimezoneError("Zonenname ist leer")
    try:
        return ZoneInfo(name.strip())
    except (ZoneInfoNotFoundError, ValueError, OSError) as exc:
        raise InvalidTimezoneError(f"Unbekannte Zeitzone: {name!r}") from exc


# --- Stufen -------------------------------------------------------------------
class ValidateInput:
    """Stufe 1: Rohtext -> geprüfte Anfrage.

    Mehrdeutige lokale Zeit (Herbst-Rücksprung) wird als erstes Auftreten
    (fold=0) gelesen; nicht existente Zeit (Frühjahrs-Lücke) wird abgelehnt.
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
            return False  # Randbereich; Überlauf meldet die Umrechnungsstufe
        return roundtrip.replace(tzinfo=None) != local.replace(tzinfo=None)


class ConvertZone:
    """Stufe 2: Berechnung in der Zielzone (über den absoluten Zeitpunkt)."""

    def run(self, value: ValidRequest) -> Conversion:
        if value.source_time.tzinfo is None:
            raise ConversionError("Quellzeit ohne Zone")
        try:
            target = value.source_time.astimezone(value.target_zone)
        except (OverflowError, ValueError) as exc:
            raise ConversionError("Ergebnis außerhalb des darstellbaren Bereichs") from exc
        return Conversion(value.source_time, target)


class VerifyResult:
    """Stufe 3: Ergebnis prüfen (gleicher Zeitpunkt, Zone, Rückumrechnung)."""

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
    """Stufe 4: Ausgabe formatieren."""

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
    """Führt die Stufen nacheinander aus."""

    def __init__(self, validate=None, convert=None, verify=None, render=None) -> None:
        self._validate = validate or ValidateInput()
        self._convert = convert or ConvertZone()
        self._verify = verify or VerifyResult()
        self._render = render or Render()

    def run(self, request: RawRequest) -> Output:
        return self._render.run(
            self._verify.run(self._convert.run(self._validate.run(request)))
        )
