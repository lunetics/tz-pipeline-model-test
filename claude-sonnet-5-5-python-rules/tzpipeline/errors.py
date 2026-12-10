"""Typed errors of the pipeline. Context lives in attributes, not only in the
text (python/idioms pass 4 rule 2)."""

from __future__ import annotations


class PipelineError(Exception):
    """Base of all expected pipeline errors; carries stage, field and value."""

    def __init__(self, stage: str, field: str, value: object, message: str) -> None:
        super().__init__(f"[{stage}] {field}={value!r}: {message}")
        self.stage = stage
        self.field = field
        self.value = value
        self.message = message


class EmptyInputError(PipelineError):
    """Required value missing or whitespace-only."""


class InvalidTimestampError(PipelineError):
    """Timestamp does not have the declared ISO-8601 shape or is not a real calendar value."""


class InvalidTimeZoneError(PipelineError):
    """Zone name is not a known IANA name."""


class OffsetZoneMismatchError(PipelineError):
    """The offset in the timestamp does not fit the stated source zone at this moment."""


class NonexistentLocalTimeError(PipelineError):
    """wall-clock time lies in a DST gap and the policy is REJECT."""


class AmbiguousLocalTimeError(PipelineError):
    """wall-clock time lies in a DST overlap and the policy is REJECT."""


class TimestampRangeError(PipelineError):
    """Result lies outside the representable range of datetime."""


class StageInputError(PipelineError):
    """A stage received a value that violates its input contract (programming error in the chain)."""


class ResultValidationError(PipelineError):
    """The computed result fails the counter-check."""
