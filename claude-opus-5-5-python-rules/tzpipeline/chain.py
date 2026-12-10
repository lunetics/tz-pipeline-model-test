"""Die Schritt-Kette: eine Stufe prüft ihre Eingabe und rechnet; `Pipeline` verkettet typsicher."""

from __future__ import annotations

from abc import ABC, abstractmethod
from typing import TYPE_CHECKING, ClassVar, Generic, TypeVar, final

if TYPE_CHECKING:
    from collections.abc import Callable

    from tzpipeline.errors import StageName

InT = TypeVar("InT")
OutT = TypeVar("OutT")
NextT = TypeVar("NextT")


class Stage(ABC, Generic[InT, OutT]):
    """Eine Pipeline-Stufe: `run` prüft zuerst die Eingabe, dann rechnet sie.

    Es gibt keinen öffentlichen Weg an `validate` vorbei: `_compute` ist nur
    über `run` erreichbar.
    """

    name: ClassVar[StageName]

    @final
    def run(self, value: InT) -> OutT:
        self.validate(value)
        return self._compute(value)

    @abstractmethod
    def validate(self, value: InT) -> None:
        """Wirft einen `PipelineError`, wenn diese Stufe die Eingabe nicht annimmt."""

    @abstractmethod
    def _compute(self, value: InT) -> OutT:
        """Rechnet; setzt voraus, dass `validate` die Eingabe angenommen hat."""


@final
class Pipeline(Generic[InT, OutT]):
    """Verkettung von Stufen; `then` nimmt nur eine Stufe, deren Eingabe zum Ausgang passt."""

    def __init__(self, run: Callable[[InT], OutT], stage_names: tuple[StageName, ...]) -> None:
        self._run = run
        self.stage_names = stage_names

    @classmethod
    def start(cls, stage: Stage[InT, OutT]) -> Pipeline[InT, OutT]:
        return cls(stage.run, (stage.name,))

    def then(self, stage: Stage[OutT, NextT]) -> Pipeline[InT, NextT]:
        previous = self._run

        def run(value: InT) -> NextT:
            return stage.run(previous(value))

        return Pipeline(run, (*self.stage_names, stage.name))

    def run(self, value: InT) -> OutT:
        return self._run(value)
