"""Zeitzonen-Pipeline als Schritt-Kette.

Ein Zeitstempel wird in Zone A entgegengenommen und durchläuft vier
Stufen nacheinander — Parsen/Validieren, Umformen in die Zielzone,
Ergebnis prüfen, Ausgeben. Jede Stufe ist eine eigene Klasse mit
(a) Validierung ihrer Eingabe (`validate`) und (b) Berechnung
(`compute`); Fehler werden als typisierte Domänen-Exceptions sichtbar
(python/idioms Durchgang 4), nie still geschluckt.

Zeit-Disziplin nach core/time.md und python/idioms Durchgang 7: der
Zeitstempel ist ein instant (ein Moment auf der Zeitachse), Zonen
stehen ausdrücklich (IANA-Namen, kein Offset als Zone), Umformung
läuft über `astimezone`, Vergleiche in UTC.
"""

from abc import ABC, abstractmethod
from dataclasses import dataclass
from datetime import UTC, datetime
from typing import ClassVar, Generic, TypeVar
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

InT = TypeVar("InT")
OutT = TypeVar("OutT")


# ---------------------------------------------------------------------------
# Domänen-Fehler (python/idioms Durchgang 4: benannte Klassen, Kontext in
# Attributen — der Text ist für Menschen, die Attribute für Aufrufer)
# ---------------------------------------------------------------------------


class PipelineError(Exception):
    """Basis aller Pipeline-Fehler; jede Stufe wirft nur eigene Typen."""


class EmptyInputError(PipelineError):
    """Ein Pflichtfeld der Eingabe ist leer (nur Whitespace zählt auch)."""

    def __init__(self, field: str) -> None:
        super().__init__(f"Pflichtfeld ist leer: {field!r}")
        self.field = field


class UnknownZoneError(PipelineError):
    """Ein Zonenname ist kein bekannter IANA-Zonen-Schlüssel."""

    def __init__(self, zone: str) -> None:
        super().__init__(f"Unbekannte Zeitzona: {zone!r}")
        self.zone = zone


class InvalidTimestampError(PipelineError):
    """Der Roheingang ist kein gültiger ISO-8601-Zeitstempel."""

    def __init__(self, raw: str) -> None:
        super().__init__(f"Kein gültiger ISO-8601-Zeitstempel: {raw!r}")
        self.raw = raw


class NaiveValueError(PipelineError):
    """Ein datetime-Wert hat keinen Offset — ein instant braucht einen."""

    def __init__(self, value: datetime) -> None:
        super().__init__(f"datetime ohne Offset (naiv): {value.isoformat()}")
        self.value = value


class WrongZoneError(PipelineError):
    """Ein geprüftes Ergebnis trägt nicht die Zielzone."""

    def __init__(self, value: datetime, expected_zone: str) -> None:
        super().__init__(
            f"Ergebnis in falscher Zone: {value.isoformat()}, erwartet: {expected_zone}"
        )
        self.value = value
        self.expected_zone = expected_zone


class ResultMismatchError(PipelineError):
    """Umformung und Original sind sich nicht einig (Instant-Verlust)."""

    def __init__(self, original: datetime, converted: datetime) -> None:
        super().__init__(
            f"Instant-Verlust bei der Umformung: {original.isoformat()} "
            f"wurde zu {converted.isoformat()}"
        )
        self.original = original
        self.converted = converted


# ---------------------------------------------------------------------------
# Value-Types (python/idioms Durchgang 3: frozen dataclass, Prüf-Invarianten
# in __post_init__; Normalisierung passiert die Stufe, nicht der Konstruktor)
# ---------------------------------------------------------------------------


@dataclass(frozen=True)
class TimestampRequest:
    """Eingabevertrag der Pipeline.

    `raw_timestamp` ist ein ISO-8601-String; `source_zone` ist Zone A
    (IANA-Name), `target_zone` Zone B (IANA-Name). Ein Eingang ohne
    Offset wird in Zone A gedeutet (ausdrückliche Fachpolitik, core/time
    Gebot 3); ein Eingang mit Offset behält seinen Offset.
    """

    raw_timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True)
class ZoneName:
    """Ein geprüfter IANA-Zonen-Name (kein Offset — ein Offset ist keine Zone)."""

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
        """Die ZoneInfo zu diesem Namen (vom Modul intern gecacht)."""
        return ZoneInfo(self.name)


@dataclass(frozen=True)
class ParsedTimestamp:
    """Geparster, awareness-fähiger Zeitstempel samt Zonen-Provenienz."""

    raw: str
    value: datetime
    source_zone: ZoneName
    target_zone: ZoneName

    def __post_init__(self) -> None:
        if self.value.tzinfo is None or self.value.utcoffset() is None:
            raise NaiveValueError(self.value)


@dataclass(frozen=True)
class ConvertedTimestamp:
    """Ein Zeitstempel, umgeformt in seine Zielzone — awareness, Zielzone gesetzt."""

    original: ParsedTimestamp
    value: datetime

    def __post_init__(self) -> None:
        if self.value.tzinfo is None or self.value.utcoffset() is None:
            raise NaiveValueError(self.value)


@dataclass(frozen=True)
class RenderedTimestamp:
    """Ausgabe: kanonische UTC-Form (Z), Menschen-Form (Offset + Zone)."""

    instant_utc: datetime
    canonical_utc: str
    human_readable: str

    def __post_init__(self) -> None:
        if self.instant_utc.tzinfo is None or self.instant_utc.utcoffset() is None:
            raise NaiveValueError(self.instant_utc)


# ---------------------------------------------------------------------------
# Die Stufen — jede mit (a) Validierung ihrer Eingabe und (b) Berechnung
# ---------------------------------------------------------------------------


class PipelineStage(ABC, Generic[InT, OutT]):
    """Eine Stufe der Schritt-Kette.

    `run` ist das Template: erst `validate` (Eingabevertrag der Stufe),
    dann `compute` (Berechnung). Stufen werfen typisierte
    Domänen-Exceptions; sie schlucken nichts.
    """

    name: ClassVar[str]

    @abstractmethod
    def validate(self, value: InT) -> None:
        """Prüft den Eingabevertrag dieser Stufe; wirft bei Verletzung."""

    @abstractmethod
    def compute(self, value: InT) -> OutT:
        """Berechnet den Stufen-Ausgang aus gültiger Eingabe."""

    def run(self, value: InT) -> OutT:
        self.validate(value)
        return self.compute(value)


class TimestampParserStage(PipelineStage[TimestampRequest, ParsedTimestamp]):
    """Stufe 1 — Eingabe validieren: leer, Zonen, ISO-8601, Naivitäts-Politik.

    Fachpolitik an der Grenze (core/time Gebote 3 und 7, entschieden hier
    und in DECISIONS.md festgehalten):
    - Leere Eingabe (auch nur Whitespace) wird abgewiesen.
    - Beide Zonen werden geprüft, auch wenn der Eingang schon einen
      Offset trägt (Fail-fast: Zonen gehören zum Eingabevertrag).
    - Ein Eingang OHNE Offset wird in Zone A gedeutet (ausdrücklich,
      nicht als Parser-Voreinstellung); ein Eingang mit Offset behält
      seinen Offset.
    - Bei DST-Überlap (wall-clock time tritt zweimal auf) gilt fold=0:
      die frühere Instanz. Bei einer DST-Lücke (wall-clock time gibt es
      nicht) verschiebt fold=0-Semantik vorwärts — beide choices sind
      hier getroffen, nicht von der Bibliothek geerbt.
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
            ZoneName(name)  # Konstruktur wirft UnknownZoneError
        try:
            datetime.fromisoformat(request.raw_timestamp)
        except ValueError as err:
            raise InvalidTimestampError(request.raw_timestamp) from err

    def compute(self, request: TimestampRequest) -> ParsedTimestamp:
        parsed = datetime.fromisoformat(request.raw_timestamp)
        if parsed.tzinfo is None:
            # Naiver Eingang: Zone A heftet sich an die wall-clock time,
            # ohne umzurechnen (replace statt astimezone).
            parsed = parsed.replace(tzinfo=ZoneName(request.source_zone).info)
        return ParsedTimestamp(
            raw=request.raw_timestamp,
            value=parsed,
            source_zone=ZoneName(request.source_zone),
            target_zone=ZoneName(request.target_zone),
        )


class ZoneConversionStage(PipelineStage[ParsedTimestamp, ConvertedTimestamp]):
    """Stufe 2 — in die Zielzone umformen.

    Die Umformung ist `astimezone`: derselbe instant, andere wall-clock
    time. Keine Arithmetik auf dem wall-clock-Wert (core/time Gebot 6).
    """

    name: ClassVar[str] = "zone-conversion"

    def validate(self, parsed: ParsedTimestamp) -> None:
        if parsed.value.tzinfo is None or parsed.value.utcoffset() is None:
            raise NaiveValueError(parsed.value)

    def compute(self, parsed: ParsedTimestamp) -> ConvertedTimestamp:
        converted = parsed.value.astimezone(parsed.target_zone.info)
        return ConvertedTimestamp(original=parsed, value=converted)


class ResultCheckStage(PipelineStage[ConvertedTimestamp, ConvertedTimestamp]):
    """Stufe 3 — Ergebnis prüfen: richtige Zone, kein Instant-Verlust.

    Der Instant-Vergleich läuft über UTC (python/idioms Durchgang 7
    Gebot 3): über `astimezone(UTC)` verglichen, damit fold-Instanzen
    und Zonen-Grenzen nicht tricksen.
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
    """Stufe 4 — ausgeben.

    Zwei Schreibweisen je Grenze (core/time Gebot 3): die maschinelle
    Form endet kanonisch auf UTC mit `Z` (RFC-3339); die Menschen-Form
    trägt den Offset der Zielzone und nennt die Zone beim Namen.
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
# Die Pipeline — verkettet die Stufen in fester Reihenfolge
# ---------------------------------------------------------------------------


class TimestampPipeline:
    """Verkettet: Parsen → Umformen → Prüfen → Ausgeben.

    Die Verkettung ist explizit typisiert (jeder Zwischentyp bekannt);
    ein generischer Stufen-Loop bräuchte `Any`-Casts und bringt nichts.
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
