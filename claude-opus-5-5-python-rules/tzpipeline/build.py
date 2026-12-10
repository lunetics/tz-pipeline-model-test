"""Baut die vollständige Kette: Parse → Localize → Convert → Verify → Format."""

from __future__ import annotations

from tzpipeline.chain import Pipeline
from tzpipeline.model import FormattedResult, GapPolicy, OverlapPolicy, RawInput
from tzpipeline.stages import ConvertStage, FormatStage, LocalizeStage, ParseStage, VerifyStage


def build_pipeline(
    *,
    gap_policy: GapPolicy = GapPolicy.REJECT,
    overlap_policy: OverlapPolicy = OverlapPolicy.REJECT,
) -> Pipeline[RawInput, FormattedResult]:
    """Die Politik für DST gap und DST overlap wählt der Aufrufer; ohne Wahl wird abgewiesen."""
    return (
        Pipeline.start(ParseStage())
        .then(LocalizeStage(gap_policy=gap_policy, overlap_policy=overlap_policy))
        .then(ConvertStage())
        .then(VerifyStage())
        .then(FormatStage())
    )
