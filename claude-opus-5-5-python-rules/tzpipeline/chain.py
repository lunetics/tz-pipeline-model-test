"""The step chain: a stage checks its input and computes; `Pipeline` chains type-safely."""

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
    """One pipeline stage: `run` checks the input first, then computes.

    There is no public way past `validate`: `_compute` is reachable only
    via `run`.
    """

    name: ClassVar[StageName]

    @final
    def run(self, value: InT) -> OutT:
        self.validate(value)
        return self._compute(value)

    @abstractmethod
    def validate(self, value: InT) -> None:
        """Throws a `PipelineError` when this stage does not accept the input."""

    @abstractmethod
    def _compute(self, value: InT) -> OutT:
        """Computes; assumes `validate` has accepted the input."""


@final
class Pipeline(Generic[InT, OutT]):
    """Chaining of stages; `then` accepts only a stage whose input matches the output."""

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
