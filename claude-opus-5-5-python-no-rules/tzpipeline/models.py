"""Unveränderliche Datenträger zwischen den Pipeline-Stufen sowie Policies.

Jede Stufe hat einen eigenen Ein- und Ausgabetyp. Dadurch ist die
Reihenfolge der Kette bereits statisch typgeprüft: Eine Stufe kann nur an
eine Vorstufe gehängt werden, deren Ausgabetyp sie als Eingabe akzeptiert.

Datenfluss::

    ConversionRequest ─parse→ ParsedRequest ─localize→ LocalizedTime
        ─convert→ ConvertedTime ─verify→ VerifiedConversion ─format→ FormattedResult
"""

from dataclasses import dataclass
from datetime import datetime, timedelta
from enum import Enum
from zoneinfo import ZoneInfo

# --------------------------------------------------------------------------
# Policies für Zeitumstellungen
# --------------------------------------------------------------------------


class AmbiguousTimePolicy(Enum):
    """Umgang mit Ortszeiten, die bei der Rückstellung doppelt vorkommen."""

    RAISE = "raise"
    """Fehler auslösen (Standard): keine stille Annahme."""
    EARLIER = "earlier"
    """Erstes Vorkommen wählen (``fold=0``, meist noch Sommerzeit)."""
    LATER = "later"
    """Zweites Vorkommen wählen (``fold=1``, meist schon Normalzeit)."""


class NonexistentTimePolicy(Enum):
    """Umgang mit Ortszeiten, die bei der Vorstellung übersprungen werden."""

    RAISE = "raise"
    """Fehler auslösen (Standard): keine stille Annahme."""
    SHIFT_FORWARD = "shift-forward"
    """Um die Länge der Lücke nach vorn verschieben (02:30 → 03:30)."""


class LocalTimeResolution(Enum):
    """Protokolliert, wie die Quell-Ortszeit einem Zeitpunkt zugeordnet wurde."""

    UNIQUE = "eindeutig"
    OFFSET_DISAMBIGUATED = "mehrdeutig, durch Offset im Zeitstempel aufgelöst"
    AMBIGUOUS_EARLIER = "mehrdeutig, erstes Vorkommen gewählt (Policy EARLIER)"
    AMBIGUOUS_LATER = "mehrdeutig, zweites Vorkommen gewählt (Policy LATER)"
    GAP_SHIFTED_FORWARD = "in Zeitumstellungslücke, nach vorn verschoben (Policy SHIFT_FORWARD)"


# --------------------------------------------------------------------------
# Datenträger der Stufen
# --------------------------------------------------------------------------


@dataclass(frozen=True, slots=True)
class ConversionRequest:
    """Rohe, unvalidierte Eingabe – so, wie sie von außen kommt.

    Attributes:
        timestamp: ISO-8601-Datum mit Uhrzeit als Ortszeit der Quellzone,
            optional mit UTC-Offset (z. B. ``2026-10-25T02:30+01:00``).
        source_zone: IANA-Name der Quellzone (Zone A), z. B. ``Europe/Berlin``.
        target_zone: IANA-Name der Zielzone (Zone B), z. B. ``Asia/Tokyo``.
    """

    timestamp: str
    source_zone: str
    target_zone: str


@dataclass(frozen=True, slots=True)
class ParsedRequest:
    """Syntaktisch gültige Eingabe: geparste Wanduhrzeit und aufgelöste Zonen.

    Attributes:
        wall_time: naive Wanduhrzeit der Quellzone.
        utc_offset: im Zeitstempel explizit angegebener Offset, sonst None.
        source_zone: Quellzone.
        target_zone: Zielzone.
    """

    wall_time: datetime
    utc_offset: timedelta | None
    source_zone: ZoneInfo
    target_zone: ZoneInfo


@dataclass(frozen=True, slots=True)
class LocalizedTime:
    """Eindeutiger Zeitpunkt in der Quellzone.

    Attributes:
        moment: zonenbehafteter Zeitpunkt, ``tzinfo`` ist die Quellzone.
        target_zone: Zielzone für die nächste Stufe.
        resolution: wie Zeitumstellungen bei der Zuordnung behandelt wurden.
    """

    moment: datetime
    target_zone: ZoneInfo
    resolution: LocalTimeResolution


@dataclass(frozen=True, slots=True)
class ConvertedTime:
    """Ergebnis der Umrechnung, noch ungeprüft.

    Attributes:
        source: Zeitpunkt in der Quellzone.
        target: derselbe Zeitpunkt in der Zielzone.
        target_zone: angeforderte Zielzone (zum Gegenprüfen von ``target``).
        resolution: unverändert aus :class:`LocalizedTime` übernommen.
    """

    source: datetime
    target: datetime
    target_zone: ZoneInfo
    resolution: LocalTimeResolution


@dataclass(frozen=True, slots=True)
class VerifiedConversion:
    """Geprüftes Umrechnungsergebnis.

    Attributes:
        source: Zeitpunkt in der Quellzone.
        target: derselbe Zeitpunkt in der Zielzone.
        resolution: Zuordnung der Quell-Ortszeit.
        day_shift: Kalendertage zwischen Quell- und Zieldatum
            (+1 = Ziel liegt am Folgetag, -1 = am Vortag, 0 = gleicher Tag).
    """

    source: datetime
    target: datetime
    resolution: LocalTimeResolution
    day_shift: int


@dataclass(frozen=True, slots=True)
class FormattedResult:
    """Ausgabefertiges Ergebnis.

    Attributes:
        conversion: das zugrunde liegende geprüfte Ergebnis.
        iso: maschinenlesbarer Zielzeitpunkt (ISO 8601 mit Offset).
        display: menschenlesbare Zeile für Zone B inkl. Tageswechsel und Hinweisen.
    """

    conversion: VerifiedConversion
    iso: str
    display: str

    def __str__(self) -> str:
        return self.display
