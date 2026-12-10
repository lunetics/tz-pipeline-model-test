"""Stage 2: map the wall time of the source zone to a unique instant."""

from datetime import UTC, datetime, timedelta, timezone
from typing import ClassVar, assert_never
from zoneinfo import ZoneInfo

from tzpipeline.errors import (
    AmbiguousLocalTimeError,
    DateOverflowError,
    NonexistentLocalTimeError,
    OffsetMismatchError,
    StageContractError,
)
from tzpipeline.models import (
    AmbiguousTimePolicy,
    LocalizedTime,
    LocalTimeResolution,
    NonexistentTimePolicy,
    ParsedRequest,
)
from tzpipeline.stage import Stage
from tzpipeline.timemath import round_trips, utc_offset_of


class LocalizeStage(Stage[ParsedRequest, LocalizedTime]):
    """Maps the wall time, taking DST transitions into account.

    Cases:

    * **unique** – the normal case.
    * **gap** (spring forward, e.g. 02:30 on the last March Sunday in Berlin):
      error or shift per :class:`NonexistentTimePolicy`.
    * **repeated hour** (fall back, e.g. 02:30 on the last October Sunday):
      error or selection per :class:`AmbiguousTimePolicy`.
    * **explicit offset** in the timestamp: pins the instant; the offset must
      match the source zone, else :class:`OffsetMismatchError`.

    Both policies default to ``RAISE``.
    """

    name: ClassVar[str] = "localize"

    def __init__(
        self,
        ambiguous: AmbiguousTimePolicy = AmbiguousTimePolicy.RAISE,
        nonexistent: NonexistentTimePolicy = NonexistentTimePolicy.RAISE,
    ) -> None:
        self._ambiguous = ambiguous
        self._nonexistent = nonexistent

    def validate(self, data: ParsedRequest) -> None:
        if data.wall_time.tzinfo is not None:
            raise StageContractError(
                "wall_time muss naiv sein; ein Offset gehört in ParsedRequest.utc_offset."
            )

    def compute(self, data: ParsedRequest) -> LocalizedTime:
        try:
            if data.utc_offset is None:
                moment, resolution = self._from_wall_time(data.wall_time, data.source_zone)
            else:
                moment, resolution = _from_explicit_offset(
                    data.wall_time, data.utc_offset, data.source_zone
                )
        except OverflowError as error:
            raise DateOverflowError(
                f"{data.wall_time.isoformat(sep=' ')} in {data.source_zone.key} "
                f"lässt sich nicht als UTC-Zeitpunkt darstellen"
            ) from error
        return LocalizedTime(moment=moment, target_zone=data.target_zone, resolution=resolution)

    def _from_wall_time(
        self, wall_time: datetime, zone: ZoneInfo
    ) -> tuple[datetime, LocalTimeResolution]:
        earlier = wall_time.replace(tzinfo=zone, fold=0)
        later = wall_time.replace(tzinfo=zone, fold=1)
        offset_before, offset_after = utc_offset_of(earlier), utc_offset_of(later)

        if not round_trips(earlier):
            match self._nonexistent:
                case NonexistentTimePolicy.RAISE:
                    raise NonexistentLocalTimeError(
                        wall_time, zone.key, offset_before, offset_after
                    )
                case NonexistentTimePolicy.SHIFT_FORWARD:
                    return _shift_out_of_gap(earlier), LocalTimeResolution.GAP_SHIFTED_FORWARD
                case _:
                    assert_never(self._nonexistent)

        if offset_before != offset_after:
            match self._ambiguous:
                case AmbiguousTimePolicy.RAISE:
                    raise AmbiguousLocalTimeError(wall_time, zone.key, offset_before, offset_after)
                case AmbiguousTimePolicy.EARLIER:
                    return earlier, LocalTimeResolution.AMBIGUOUS_EARLIER
                case AmbiguousTimePolicy.LATER:
                    return later, LocalTimeResolution.AMBIGUOUS_LATER
                case _:
                    assert_never(self._ambiguous)

        return earlier, LocalTimeResolution.UNIQUE


def _shift_out_of_gap(earlier: datetime) -> datetime:
    """Shifts a local time out of a gap forward by exactly its length.

    ``fold=0`` computes inside a gap with the offset *before* the transition
    (PEP 495). The way via UTC back into the zone therefore lands at
    wall time + gap length (Berlin: 02:30 → 03:30). A direct
    ``astimezone(zone)`` call would do nothing, since the zone is already set.
    """
    return earlier.astimezone(UTC).astimezone(earlier.tzinfo)


def _from_explicit_offset(
    wall_time: datetime, offset: timedelta, zone: ZoneInfo
) -> tuple[datetime, LocalTimeResolution]:
    moment = wall_time.replace(tzinfo=timezone(offset)).astimezone(zone)
    zone_offset = utc_offset_of(moment)
    if zone_offset != offset:
        raise OffsetMismatchError(wall_time, zone.key, offset, zone_offset)
    earlier = wall_time.replace(tzinfo=zone, fold=0)
    later = wall_time.replace(tzinfo=zone, fold=1)
    # If the offset fits, the local time exists; differing fold offsets then
    # mean a repeated hour that the offset has just disambiguated.
    if utc_offset_of(earlier) != utc_offset_of(later):
        return moment, LocalTimeResolution.OFFSET_DISAMBIGUATED
    return moment, LocalTimeResolution.UNIQUE
