"""Type-safe chaining of stages into a pipeline."""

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
    """Immutable chain of stages: ``SourceT`` in, ``ResultT`` out.

    Built exclusively via :meth:`start` and :meth:`then`; only that way does
    the type checker verify that the output type of each stage matches the
    input type of the next::

        pipeline = Pipeline.start(ParseStage()).then(LocalizeStage())

    ``then`` does not modify the pipeline, it returns a new one – pipelines
    are thus safely reusable and shareable.
    """

    stages: tuple[Stage[Any, Any], ...]

    def __post_init__(self) -> None:
        if not self.stages:
            raise ValueError("Eine Pipeline benötigt mindestens eine Stufe.")

    @staticmethod
    def start(first: Stage[FirstInT, FirstOutT]) -> Pipeline[FirstInT, FirstOutT]:
        """Starts a pipeline with its first stage."""
        return Pipeline((first,))

    def then(self, stage: Stage[ResultT, NextT]) -> Pipeline[SourceT, NextT]:
        """Returns a new pipeline that additionally runs ``stage``."""
        return Pipeline((*self.stages, stage))

    @property
    def stage_names(self) -> tuple[str, ...]:
        """Names of the stages in execution order."""
        return tuple(stage.name for stage in self.stages)

    def run(self, data: SourceT) -> ResultT:
        """Runs all stages one after another.

        Raises:
            PipelineError: (or a subclass) at the first error; the following
                stages then do not run. ``error.stage`` names the failed
                stage.
        """
        current: Any = data
        for stage in self.stages:
            current = stage.run(current)
        return cast(ResultT, current)
