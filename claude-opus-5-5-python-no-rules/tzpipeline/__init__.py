"""Zeitzonen-Pipeline: Zeitstempel aus Zone A über eine Stufenkette nach Zone B.

Schnellstart::

    from tzpipeline import ConversionRequest, build_pipeline

    result = build_pipeline().run(
        ConversionRequest("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo")
    )
    print(result.display)  # 2027-01-01 07:30:00 JST (UTC+09:00) [Asia/Tokyo], +1 Tag
"""

from tzpipeline.errors import (
    AmbiguousLocalTimeError,
    DateOverflowError,
    EmptyInputError,
    InputError,
    InvalidTimestampError,
    InvalidTimezoneError,
    LocalTimeError,
    NonexistentLocalTimeError,
    OffsetMismatchError,
    PipelineError,
    ResultVerificationError,
    StageContractError,
)
from tzpipeline.factory import build_pipeline
from tzpipeline.models import (
    AmbiguousTimePolicy,
    ConversionRequest,
    ConvertedTime,
    FormattedResult,
    LocalizedTime,
    LocalTimeResolution,
    NonexistentTimePolicy,
    ParsedRequest,
    VerifiedConversion,
)
from tzpipeline.pipeline import Pipeline
from tzpipeline.stage import Stage

__all__ = [
    "AmbiguousLocalTimeError",
    "AmbiguousTimePolicy",
    "ConversionRequest",
    "ConvertedTime",
    "DateOverflowError",
    "EmptyInputError",
    "FormattedResult",
    "InputError",
    "InvalidTimestampError",
    "InvalidTimezoneError",
    "LocalTimeError",
    "LocalTimeResolution",
    "LocalizedTime",
    "NonexistentLocalTimeError",
    "NonexistentTimePolicy",
    "OffsetMismatchError",
    "ParsedRequest",
    "Pipeline",
    "PipelineError",
    "ResultVerificationError",
    "Stage",
    "StageContractError",
    "VerifiedConversion",
    "build_pipeline",
]
