"""Zusammenbau der Standard-Pipeline."""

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
    """Baut die Kette parse → localize → convert → verify → format.

    Args:
        ambiguous: Umgang mit doppelt vorkommenden Ortszeiten (Rückstellung).
        nonexistent: Umgang mit übersprungenen Ortszeiten (Vorstellung).
    """
    return (
        Pipeline.start(ParseStage())
        .then(LocalizeStage(ambiguous=ambiguous, nonexistent=nonexistent))
        .then(ConvertStage())
        .then(VerifyStage())
        .then(FormatStage())
    )
