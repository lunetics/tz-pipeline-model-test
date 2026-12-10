"""Stage 5: format the verified result for zone B into output-ready form."""

from typing import ClassVar

from tzpipeline.errors import StageContractError
from tzpipeline.models import FormattedResult, LocalTimeResolution, VerifiedConversion
from tzpipeline.stage import Stage
from tzpipeline.timemath import format_utc_offset, utc_offset_of, zone_of


class FormatStage(Stage[VerifiedConversion, FormattedResult]):
    """Produces ISO-8601 text and a human-readable line.

    The stage deliberately does not write to stdout itself: it returns text,
    printing is left to the caller (demo/CLI). This keeps it testable without
    redirecting stdout.

    Example of ``display``::

        2027-01-01 07:30:00 JST (UTC+09:00) [Asia/Tokyo], +1 Tag
    """

    name: ClassVar[str] = "format"

    def validate(self, data: VerifiedConversion) -> None:
        if zone_of(data.target) is None:
            raise StageContractError("VerifiedConversion.target muss eine ZoneInfo tragen.")
        if zone_of(data.source) is None:
            raise StageContractError("VerifiedConversion.source muss eine ZoneInfo tragen.")
        actual_shift = (data.target.date() - data.source.date()).days
        if data.day_shift != actual_shift:
            raise StageContractError(
                f"day_shift={data.day_shift} widerspricht den Daten "
                f"({data.source.date()} → {data.target.date()} = {actual_shift})."
            )

    def compute(self, data: VerifiedConversion) -> FormattedResult:
        return FormattedResult(
            conversion=data,
            iso=data.target.isoformat(),
            display=_display_line(data),
        )


def _display_line(data: VerifiedConversion) -> str:
    target = data.target
    parts = [
        f"{target.replace(tzinfo=None).isoformat(sep=' ')} {target.tzname()} "
        f"(UTC{format_utc_offset(utc_offset_of(target))}) [{target.tzinfo}]"
    ]
    if data.day_shift:
        parts.append(describe_day_shift(data.day_shift))
    line = ", ".join(parts)
    if data.resolution is not LocalTimeResolution.UNIQUE:
        line += f" – Hinweis: Quellzeit {data.resolution.value}"
    return line


def describe_day_shift(day_shift: int) -> str:
    """``+1 Tag``, ``-2 Tage``, ``gleicher Tag`` … (return literals stay German)."""
    if day_shift == 0:
        return "gleicher Tag"
    unit = "Tag" if abs(day_shift) == 1 else "Tage"
    return f"{day_shift:+d} {unit}"
