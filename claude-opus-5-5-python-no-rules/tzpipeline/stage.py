"""Abstract pipeline stage: input validation + computation."""

from abc import ABC, abstractmethod
from typing import ClassVar, Generic, TypeVar

from tzpipeline.errors import PipelineError

InT_contra = TypeVar("InT_contra", contravariant=True)
OutT_co = TypeVar("OutT_co", covariant=True)


class Stage(ABC, Generic[InT_contra, OutT_co]):
    """One stage of the pipeline.

    Subclasses implement exactly two things:

    * :meth:`validate` – checks the input and raises a typed
      :class:`~tzpipeline.errors.PipelineError` on violation;
    * :meth:`compute` – computes the output; may rely on ``validate`` having
      succeeded beforehand.

    :meth:`run` combines both in a fixed order (Template Method) and writes
    the stage name into every domain error. Other exceptions
    (programming errors) are passed through unchanged.
    """

    name: ClassVar[str]
    """Short, stable identifier of the stage for error messages and logs."""

    def run(self, data: InT_contra) -> OutT_co:
        """Validates ``data`` and then computes the result."""
        try:
            self.validate(data)
            return self.compute(data)
        except PipelineError as error:
            if error.stage is None:
                error.stage = self.name
            raise

    @abstractmethod
    def validate(self, data: InT_contra) -> None:
        """Checks the input of this stage; raises PipelineError on violation."""

    @abstractmethod
    def compute(self, data: InT_contra) -> OutT_co:
        """Computes the output of this stage from a validated input."""
