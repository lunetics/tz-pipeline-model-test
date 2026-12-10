"""Typisierte Fehler der Pipeline. Kontext steht in Attributen, nicht nur im Text
(python/idioms Durchgang 4 Gebot 2)."""

from __future__ import annotations


class PipelineError(Exception):
    """Basis aller erwarteten Pipeline-Fehler; trägt Stufe, Feld und Wert."""

    def __init__(self, stage: str, field: str, value: object, message: str) -> None:
        super().__init__(f"[{stage}] {field}={value!r}: {message}")
        self.stage = stage
        self.field = field
        self.value = value
        self.message = message


class EmptyInputError(PipelineError):
    """Pflichtwert fehlt oder ist nur Leerraum."""


class InvalidTimestampError(PipelineError):
    """Zeitstempel hat nicht die deklarierte ISO-8601-Form oder ist kein echter Kalenderwert."""


class InvalidTimeZoneError(PipelineError):
    """Zonenname ist kein bekannter IANA-Name."""


class OffsetZoneMismatchError(PipelineError):
    """Der Offset im Zeitstempel passt nicht zur genannten Quellzone zu diesem Moment."""


class NonexistentLocalTimeError(PipelineError):
    """wall-clock time liegt in einem DST gap und die Politik lautet REJECT."""


class AmbiguousLocalTimeError(PipelineError):
    """wall-clock time liegt in einem DST overlap und die Politik lautet REJECT."""


class TimestampRangeError(PipelineError):
    """Ergebnis liegt außerhalb des darstellbaren Bereichs von datetime."""


class StageInputError(PipelineError):
    """Eine Stufe bekam einen Wert, der ihren Eingabevertrag verletzt (Programmierfehler der Kette)."""


class ResultValidationError(PipelineError):
    """Das berechnete Ergebnis besteht die Gegenprobe nicht."""
