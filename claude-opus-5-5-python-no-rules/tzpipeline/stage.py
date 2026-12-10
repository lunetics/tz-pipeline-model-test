"""Abstrakte Pipeline-Stufe: Validierung der Eingabe + Berechnung."""

from abc import ABC, abstractmethod
from typing import ClassVar, Generic, TypeVar

from tzpipeline.errors import PipelineError

InT_contra = TypeVar("InT_contra", contravariant=True)
OutT_co = TypeVar("OutT_co", covariant=True)


class Stage(ABC, Generic[InT_contra, OutT_co]):
    """Eine Stufe der Pipeline.

    Unterklassen implementieren genau zwei Dinge:

    * :meth:`validate` – prüft die Eingabe und löst bei Verstoß einen
      typisierten :class:`~tzpipeline.errors.PipelineError` aus;
    * :meth:`compute` – berechnet die Ausgabe; darf sich darauf verlassen,
      dass ``validate`` vorher erfolgreich war.

    :meth:`run` verbindet beides in fester Reihenfolge (Template Method)
    und trägt den Stufennamen in jeden fachlichen Fehler ein. Andere
    Exceptions (Programmierfehler) werden unverändert durchgereicht.
    """

    name: ClassVar[str]
    """Kurzer, stabiler Bezeichner der Stufe für Fehlermeldungen und Logs."""

    def run(self, data: InT_contra) -> OutT_co:
        """Validiert ``data`` und berechnet anschließend das Ergebnis."""
        try:
            self.validate(data)
            return self.compute(data)
        except PipelineError as error:
            if error.stage is None:
                error.stage = self.name
            raise

    @abstractmethod
    def validate(self, data: InT_contra) -> None:
        """Prüft die Eingabe dieser Stufe; löst bei Verstoß PipelineError aus."""

    @abstractmethod
    def compute(self, data: InT_contra) -> OutT_co:
        """Berechnet die Ausgabe dieser Stufe aus einer validierten Eingabe."""
