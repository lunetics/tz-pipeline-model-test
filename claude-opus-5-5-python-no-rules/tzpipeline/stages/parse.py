"""Stufe 1: Rohe Eingabe validieren und parsen."""

from datetime import date, datetime
from functools import cache
from typing import ClassVar
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError, available_timezones

from tzpipeline.errors import EmptyInputError, InvalidTimestampError, InvalidTimezoneError
from tzpipeline.models import ConversionRequest, ParsedRequest
from tzpipeline.stage import Stage


class ParseStage(Stage[ConversionRequest, ParsedRequest]):
    """Prüft die Pflichtfelder, parst den Zeitstempel und löst beide Zonen auf.

    * Umgebender Leerraum wird in allen Feldern entfernt.
    * Zeitstempel: ISO 8601 (``datetime.fromisoformat``), Uhrzeit ist Pflicht.
      Ein optionaler UTC-Offset wird separat übergeben und erst in der
      nächsten Stufe gegen die Quellzone geprüft.
    * Zonen: IANA-Namen in exakter Schreibweise (``Europe/Berlin``),
      abgeglichen gegen ``zoneinfo.available_timezones()``.
    """

    name: ClassVar[str] = "parse"

    def validate(self, data: ConversionRequest) -> None:
        for field_name, value in (
            ("timestamp", data.timestamp),
            ("source_zone", data.source_zone),
            ("target_zone", data.target_zone),
        ):
            if not value.strip():
                raise EmptyInputError(field_name)

    def compute(self, data: ConversionRequest) -> ParsedRequest:
        parsed = _parse_timestamp(data.timestamp.strip())
        return ParsedRequest(
            wall_time=parsed.replace(tzinfo=None),
            utc_offset=parsed.utcoffset(),
            source_zone=_resolve_zone("source_zone", data.source_zone.strip()),
            target_zone=_resolve_zone("target_zone", data.target_zone.strip()),
        )


def _parse_timestamp(text: str) -> datetime:
    if _is_date_only(text):
        raise InvalidTimestampError(text, "Uhrzeit fehlt (erwartet z. B. 2026-03-29T14:30).")
    try:
        return datetime.fromisoformat(text)
    except ValueError as error:
        raise InvalidTimestampError(text, f"kein gültiges ISO-8601-Datum ({error}).") from error


def _is_date_only(text: str) -> bool:
    # fromisoformat akzeptiert auch reine Daten und ergänzt dann stillschweigend
    # 00:00 – genau diese stille Annahme wollen wir nicht.
    try:
        date.fromisoformat(text)
    except ValueError:
        return False
    return True


def _resolve_zone(field_name: str, zone_name: str) -> ZoneInfo:
    # Exakter Abgleich gegen die Zonenliste statt nur ZoneInfo(...): Auf
    # Dateisystemen ohne Groß-/Kleinschreibung (macOS) würde "europe/berlin"
    # sonst laden, unter Linux nicht. Pfade wie "../x" fallen hier ebenfalls
    # heraus, bevor das Dateisystem berührt wird.
    if zone_name not in _known_zone_keys():
        raise InvalidTimezoneError(
            field_name, zone_name, "in der IANA-Zeitzonendatenbank nicht gefunden."
        )
    try:
        return ZoneInfo(zone_name)
    except (ZoneInfoNotFoundError, ValueError, OSError) as error:
        # Gelistet, aber nicht ladbar (z. B. fehlende Leserechte, defekte Datei).
        raise InvalidTimezoneError(field_name, zone_name, f"nicht ladbar ({error}).") from error


@cache
def _known_zone_keys() -> frozenset[str]:
    """Alle Zonenschlüssel der Datenbank; einmalig ermittelt (Verzeichnisscan)."""
    return frozenset(available_timezones())
