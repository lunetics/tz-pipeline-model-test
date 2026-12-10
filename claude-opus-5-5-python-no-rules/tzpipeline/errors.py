"""Typisierte Fehlerhierarchie der Zeitzonen-Pipeline.

Jeder fachliche Fehler ist eine eigene Klasse, damit Aufrufer gezielt
reagieren können (``except InvalidTimezoneError``) statt Meldungstexte zu
parsen. Alle Fehler erben von :class:`PipelineError`; die Pipeline-Stufe,
in der ein Fehler auftrat, wird beim Durchlaufen von ``Stage.run`` in
``PipelineError.stage`` eingetragen.

Hierarchie::

    PipelineError
    ├── InputError                    Eingabe ist fachlich unbrauchbar
    │   ├── EmptyInputError
    │   ├── InvalidTimestampError
    │   ├── InvalidTimezoneError
    │   ├── OffsetMismatchError
    │   └── LocalTimeError            Ortszeit kollidiert mit Zeitumstellung
    │       ├── NonexistentLocalTimeError
    │       └── AmbiguousLocalTimeError
    ├── DateOverflowError             Ergebnis außerhalb des datetime-Bereichs
    ├── StageContractError            Stufe erhielt Daten, die ihren Vertrag verletzen
    └── ResultVerificationError       Ergebnisprüfung schlug fehl
"""

from datetime import datetime, timedelta

from tzpipeline.timemath import format_utc_offset


class PipelineError(Exception):
    """Basisklasse aller Pipeline-Fehler."""

    def __init__(self, message: str) -> None:
        super().__init__(message)
        self.message = message
        # Wird von Stage.run gesetzt; None, solange der Fehler noch keine
        # Stufe durchlaufen hat (z. B. direkt in einem Test erzeugt).
        self.stage: str | None = None

    def __str__(self) -> str:
        if self.stage is None:
            return self.message
        return f"[{self.stage}] {self.message}"


# --------------------------------------------------------------------------
# Eingabefehler
# --------------------------------------------------------------------------


class InputError(PipelineError):
    """Die Eingabe ist fachlich unbrauchbar; der Aufrufer muss sie korrigieren."""


class EmptyInputError(InputError):
    """Ein Pflichtfeld ist leer oder besteht nur aus Leerraum."""

    def __init__(self, field_name: str) -> None:
        super().__init__(f"Pflichtfeld '{field_name}' ist leer.")
        self.field_name = field_name


class InvalidTimestampError(InputError):
    """Der Zeitstempel ist kein gültiges ISO-8601-Datum mit Uhrzeit."""

    def __init__(self, value: str, reason: str) -> None:
        super().__init__(f"Ungültiger Zeitstempel {value!r}: {reason}")
        self.value = value
        self.reason = reason


class InvalidTimezoneError(InputError):
    """Der Zeitzonenname ist in der IANA-Zeitzonendatenbank unbekannt oder ungültig."""

    def __init__(self, field_name: str, zone_name: str, reason: str) -> None:
        super().__init__(f"Ungültige Zeitzone {zone_name!r} in Feld '{field_name}': {reason}")
        self.field_name = field_name
        self.zone_name = zone_name
        self.reason = reason


class OffsetMismatchError(InputError):
    """Der im Zeitstempel angegebene UTC-Offset passt nicht zur Quellzone."""

    def __init__(
        self,
        wall_time: datetime,
        zone_key: str,
        given_offset: timedelta,
        zone_offset: timedelta,
    ) -> None:
        super().__init__(
            f"Offset UTC{format_utc_offset(given_offset)} passt nicht zu "
            f"{zone_key}: Für diesen Zeitpunkt gilt dort "
            f"UTC{format_utc_offset(zone_offset)} "
            f"(Ortszeit {wall_time.isoformat(sep=' ')})."
        )
        self.wall_time = wall_time
        self.zone_key = zone_key
        self.given_offset = given_offset
        self.zone_offset = zone_offset


class LocalTimeError(InputError):
    """Basisklasse für Ortszeiten, die an einer Zeitumstellung scheitern."""

    def __init__(
        self,
        message: str,
        wall_time: datetime,
        zone_key: str,
        offset_before: timedelta,
        offset_after: timedelta,
    ) -> None:
        super().__init__(message)
        self.wall_time = wall_time
        self.zone_key = zone_key
        self.offset_before = offset_before
        self.offset_after = offset_after


class NonexistentLocalTimeError(LocalTimeError):
    """Die Ortszeit fällt in eine Lücke (z. B. Umstellung auf Sommerzeit)."""

    def __init__(
        self,
        wall_time: datetime,
        zone_key: str,
        offset_before: timedelta,
        offset_after: timedelta,
    ) -> None:
        super().__init__(
            f"Ortszeit {wall_time.isoformat(sep=' ')} existiert in {zone_key} "
            f"nicht (Zeitumstellung UTC{format_utc_offset(offset_before)} → "
            f"UTC{format_utc_offset(offset_after)}).",
            wall_time,
            zone_key,
            offset_before,
            offset_after,
        )


class AmbiguousLocalTimeError(LocalTimeError):
    """Die Ortszeit kommt zweimal vor (z. B. Rückstellung auf Normalzeit)."""

    def __init__(
        self,
        wall_time: datetime,
        zone_key: str,
        offset_before: timedelta,
        offset_after: timedelta,
    ) -> None:
        super().__init__(
            f"Ortszeit {wall_time.isoformat(sep=' ')} ist in {zone_key} "
            f"mehrdeutig (UTC{format_utc_offset(offset_before)} oder "
            f"UTC{format_utc_offset(offset_after)}). Offset im Zeitstempel "
            f"angeben oder eine AmbiguousTimePolicy wählen.",
            wall_time,
            zone_key,
            offset_before,
            offset_after,
        )


# --------------------------------------------------------------------------
# Verarbeitungsfehler
# --------------------------------------------------------------------------


class DateOverflowError(PipelineError):
    """Das (Zwischen-)Ergebnis liegt außerhalb von datetime.min … datetime.max."""

    def __init__(self, description: str) -> None:
        super().__init__(f"Datumsbereich überschritten: {description} (erlaubt: Jahr 1 bis 9999).")
        self.description = description


class StageContractError(PipelineError):
    """Eine Stufe erhielt Eingabedaten, die ihren Vertrag verletzen.

    Tritt bei korrekt verketteter Standard-Pipeline nicht auf; er schützt
    jede Stufe, wenn sie einzeln oder mit fremden Vorstufen verwendet wird.
    """


class ResultVerificationError(PipelineError):
    """Die Prüfung des Umrechnungsergebnisses hat eine Inkonsistenz gefunden."""
