"""Typsichere Verkettung von Stufen zu einer Pipeline."""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Generic, TypeVar, cast

from tzpipeline.stage import Stage

SourceT = TypeVar("SourceT")
ResultT = TypeVar("ResultT")
NextT = TypeVar("NextT")
FirstInT = TypeVar("FirstInT")
FirstOutT = TypeVar("FirstOutT")


@dataclass(frozen=True, slots=True)
class Pipeline(Generic[SourceT, ResultT]):
    """Unveränderliche Kette von Stufen: ``SourceT`` hinein, ``ResultT`` heraus.

    Aufbau ausschließlich über :meth:`start` und :meth:`then`; nur so prüft
    der Typchecker, dass der Ausgabetyp jeder Stufe zum Eingabetyp der
    nächsten passt::

        pipeline = Pipeline.start(ParseStage()).then(LocalizeStage())

    ``then`` verändert die Pipeline nicht, sondern liefert eine neue –
    Pipelines sind dadurch gefahrlos wiederverwendbar und teilbar.
    """

    stages: tuple[Stage[Any, Any], ...]

    def __post_init__(self) -> None:
        if not self.stages:
            raise ValueError("Eine Pipeline benötigt mindestens eine Stufe.")

    @staticmethod
    def start(first: Stage[FirstInT, FirstOutT]) -> Pipeline[FirstInT, FirstOutT]:
        """Beginnt eine Pipeline mit ihrer ersten Stufe."""
        return Pipeline((first,))

    def then(self, stage: Stage[ResultT, NextT]) -> Pipeline[SourceT, NextT]:
        """Liefert eine neue Pipeline, die zusätzlich ``stage`` ausführt."""
        return Pipeline((*self.stages, stage))

    @property
    def stage_names(self) -> tuple[str, ...]:
        """Namen der Stufen in Ausführungsreihenfolge."""
        return tuple(stage.name for stage in self.stages)

    def run(self, data: SourceT) -> ResultT:
        """Führt alle Stufen nacheinander aus.

        Raises:
            PipelineError: (bzw. eine Unterklasse) beim ersten Fehler; die
                folgenden Stufen laufen dann nicht mehr. ``error.stage``
                benennt die fehlgeschlagene Stufe.
        """
        current: Any = data
        for stage in self.stages:
            current = stage.run(current)
        return cast(ResultT, current)
