"""Convert an unambiguous local timestamp between named time zones."""

from dataclasses import dataclass
from datetime import UTC, datetime
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError


class PipelineError(ValueError):
    """Base error for the conversion pipeline."""


class InputError(PipelineError):
    """The request cannot be resolved to a timestamp and target zone."""


class InvalidZoneError(InputError):
    """A requested zone could not be loaded."""


class NonexistentTimeError(InputError):
    """The source clock skipped the requested local time."""


class AmbiguousTimeError(InputError):
    """The source clock showed the requested local time twice."""


class ConversionError(PipelineError):
    """The conversion step received invalid data or exceeded datetime's range."""


class VerificationError(PipelineError):
    """The converted timestamp failed an integrity check."""


class OutputError(PipelineError):
    """The formatting step requires a timestamp with a named zone."""


@dataclass(frozen=True)
class ResolvedInput:
    instant: datetime
    target_zone: ZoneInfo


@dataclass(frozen=True)
class ConvertedTime:
    instant: datetime
    target_zone: ZoneInfo
    local_time: datetime


def _parse_local_time(timestamp: str) -> datetime:
    if not isinstance(timestamp, str) or not timestamp.strip():
        raise InputError("Der Zeitstempel muss ein nicht leerer Text sein.")

    whole_seconds, separator, fraction = timestamp.strip().partition(".")
    try:
        local_time = datetime.fromisoformat(whole_seconds)
    except ValueError as error:
        raise InputError(f"Ungültiger Zeitstempel: {timestamp!r}.") from error

    if len(whole_seconds) != 19 or whole_seconds != local_time.isoformat():
        raise InputError("Erwartet wird JJJJ-MM-TTThh:mm:ss ohne UTC-Offset.")
    if separator:
        if not (1 <= len(fraction) <= 6 and fraction.isascii() and fraction.isdecimal()):
            raise InputError("Nach dem Sekundenpunkt sind 1 bis 6 Ziffern erlaubt.")
        local_time = local_time.replace(microsecond=int(fraction.ljust(6, "0")))
    return local_time


def _load_zone(name: str, role: str) -> ZoneInfo:
    if not isinstance(name, str) or not name.strip():
        raise InvalidZoneError(f"Die {role} muss ein nicht leerer IANA-Zonenname sein.")
    try:
        return ZoneInfo(name.strip())
    except (ValueError, ZoneInfoNotFoundError) as error:
        raise InvalidZoneError(f"{role} {name!r} konnte nicht geladen werden.") from error


def _resolve_instant(local_time: datetime, source_zone: ZoneInfo) -> datetime:
    possible_instants: set[datetime] = set()
    try:
        for fold in (0, 1):
            candidate = local_time.replace(tzinfo=source_zone, fold=fold)
            instant = candidate.astimezone(UTC)
            round_trip = instant.astimezone(source_zone).replace(tzinfo=None)
            if round_trip == local_time:
                possible_instants.add(instant)
    except OverflowError as error:
        raise InputError("Die Quellzeit liegt außerhalb des darstellbaren UTC-Bereichs.") from error

    if not possible_instants:
        raise NonexistentTimeError(f"{local_time.isoformat()} existiert in {source_zone.key} nicht.")
    if len(possible_instants) > 1:
        raise AmbiguousTimeError(f"{local_time.isoformat()} kommt in {source_zone.key} zweimal vor.")
    return possible_instants.pop()


def validate_input(timestamp: str, source: str, target: str) -> ResolvedInput:
    """Parse the request and resolve the local timestamp to exactly one UTC instant."""
    local_time = _parse_local_time(timestamp)
    source_zone = _load_zone(source, "Quellzone")
    target_zone = _load_zone(target, "Zielzone")
    return ResolvedInput(_resolve_instant(local_time, source_zone), target_zone)


def convert_to_target(data: ResolvedInput) -> ConvertedTime:
    """Validate the conversion input and compute the target's local time."""
    if not isinstance(data, ResolvedInput):
        raise ConversionError("Die Umformung benötigt eine validierte Eingabe.")
    if not isinstance(data.instant, datetime) or data.instant.tzinfo is not UTC:
        raise ConversionError("Die Umformung benötigt einen UTC-Zeitpunkt.")
    if not isinstance(data.target_zone, ZoneInfo) or not data.target_zone.key:
        raise ConversionError("Die Umformung benötigt eine benannte Zielzone.")
    try:
        local_time = data.instant.astimezone(data.target_zone)
    except OverflowError as error:
        raise ConversionError("Die Zielzeit liegt außerhalb des darstellbaren Bereichs.") from error
    return ConvertedTime(data.instant, data.target_zone, local_time)


def verify_result(data: ConvertedTime) -> datetime:
    """Check that the result has the requested zone and represents the original instant."""
    if not isinstance(data, ConvertedTime):
        raise VerificationError("Für die Prüfung fehlt das Umformungsergebnis.")
    if not isinstance(data.instant, datetime) or data.instant.tzinfo is not UTC:
        raise VerificationError("Für die Prüfung fehlt der ursprüngliche UTC-Zeitpunkt.")
    if not isinstance(data.target_zone, ZoneInfo) or not data.target_zone.key:
        raise VerificationError("Für die Prüfung fehlt eine benannte Zielzone.")
    local_time = data.local_time
    if not isinstance(local_time, datetime) or local_time.tzinfo is not data.target_zone:
        raise VerificationError("Die Ergebniszeit hat die falsche Zeitzone.")

    try:
        returned_instant = local_time.astimezone(UTC)
        canonical_local = returned_instant.astimezone(data.target_zone)
    except OverflowError as error:
        raise VerificationError("Die Ergebniszeit lässt sich nicht über UTC prüfen.") from error

    if returned_instant != data.instant:
        raise VerificationError("Die Ergebniszeit stellt einen anderen Zeitpunkt dar.")
    if canonical_local != local_time or canonical_local.fold != local_time.fold:
        raise VerificationError("Die Ergebniszeit ist in der Zielzone ungültig.")
    return local_time


def format_output(local_time: datetime) -> str:
    """Format a timestamp with its numeric offset and IANA zone name."""
    if not isinstance(local_time, datetime):
        raise OutputError("Die Ausgabe benötigt einen Zeitstempel.")
    zone = local_time.tzinfo
    if not isinstance(zone, ZoneInfo) or not zone.key:
        raise OutputError("Die Ausgabe benötigt eine benannte IANA-Zone.")
    return f"{local_time.isoformat()} [{zone.key}]"


def convert_timestamp(timestamp: str, source: str, target: str) -> str:
    """Run the four conversion steps in order."""
    resolved = validate_input(timestamp, source, target)
    converted = convert_to_target(resolved)
    verified = verify_result(converted)
    return format_output(verified)
