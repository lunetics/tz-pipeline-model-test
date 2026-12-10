"""Assembly of the standard pipeline."""

from tzpipeline.models import (
    AmbiguousTimePolicy,
    ConversionRequest,
    FormattedResult,
    NonexistentTimePolicy,
)
from tzpipeline.pipeline import Pipeline
from tzpipeline.stages import ConvertStage, FormatStage, LocalizeStage, ParseStage, VerifyStage


def build_pipeline(
    ambiguous: AmbiguousTimePolicy = AmbiguousTimePolicy.RAISE,
    nonexistent: NonexistentTimePolicy = NonexistentTimePolicy.RAISE,
) -> Pipeline[ConversionRequest, FormattedResult]:
    """Builds the chain parse → localize → convert → verify → format.

    Args:
        ambiguous: handling of local times that occur twice (fall back).
        nonexistent: handling of skipped local times (spring forward).
    """
    return (
        Pipeline.start(ParseStage())
        .then(LocalizeStage(ambiguous=ambiguous, nonexistent=nonexistent))
        .then(ConvertStage())
        .then(VerifyStage())
        .then(FormatStage())
    )
