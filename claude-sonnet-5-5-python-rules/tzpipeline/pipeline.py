"""The chain: fixed flow of five typed stages."""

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
    """Validate input -> resolve source -> reformat -> verify -> output."""

    validate: InputValidationStage = field(default_factory=InputValidationStage)
    resolve: SourceResolutionStage = field(default_factory=SourceResolutionStage)
    convert: ZoneConversionStage = field(default_factory=ZoneConversionStage)
    verify: ResultVerificationStage = field(default_factory=ResultVerificationStage)
    format: OutputFormattingStage = field(default_factory=OutputFormattingStage)

    def run(self, request: ConversionRequest) -> ConversionResult:
        """Throws a `PipelineError` from the first stage that fails."""
        return self.format(self.verify(self.convert(self.resolve(self.validate(request)))))


def convert_timestamp(
    timestamp: str,
    source_zone: str,
    target_zone: str,
    *,
    gap_policy: GapPolicy = GapPolicy.REJECT,
    overlap_policy: OverlapPolicy = OverlapPolicy.REJECT,
) -> ConversionResult:
    """Convenient entry point with the default chain."""
    request = ConversionRequest(timestamp, source_zone, target_zone, gap_policy, overlap_policy)
    return TimezonePipeline().run(request)
