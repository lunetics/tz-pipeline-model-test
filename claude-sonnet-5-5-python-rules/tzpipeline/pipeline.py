"""Die Kette: fester Ablauf aus fünf typisierten Stufen."""

from __future__ import annotations

from dataclasses import dataclass, field

from tzpipeline.models import ConversionRequest, ConversionResult, GapPolicy, OverlapPolicy
from tzpipeline.stages import (
    InputValidationStage,
    OutputFormattingStage,
    ResultVerificationStage,
    SourceResolutionStage,
    ZoneConversionStage,
)


@dataclass(frozen=True, slots=True)
class TimezonePipeline:
    """Eingabe validieren -> Quelle auflösen -> umformen -> prüfen -> ausgeben."""

    validate: InputValidationStage = field(default_factory=InputValidationStage)
    resolve: SourceResolutionStage = field(default_factory=SourceResolutionStage)
    convert: ZoneConversionStage = field(default_factory=ZoneConversionStage)
    verify: ResultVerificationStage = field(default_factory=ResultVerificationStage)
    format: OutputFormattingStage = field(default_factory=OutputFormattingStage)

    def run(self, request: ConversionRequest) -> ConversionResult:
        """Wirft einen `PipelineError` der ersten Stufe, die scheitert."""
        return self.format(self.verify(self.convert(self.resolve(self.validate(request)))))


def convert_timestamp(
    timestamp: str,
    source_zone: str,
    target_zone: str,
    *,
    gap_policy: GapPolicy = GapPolicy.REJECT,
    overlap_policy: OverlapPolicy = OverlapPolicy.REJECT,
) -> ConversionResult:
    """Bequemer Einstieg mit der Standardkette."""
    request = ConversionRequest(timestamp, source_zone, target_zone, gap_policy, overlap_policy)
    return TimezonePipeline().run(request)
