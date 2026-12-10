"""Demo of the timezone pipeline: `python3 demo.py`."""

from __future__ import annotations

from tzpipeline import GapPolicy, OverlapPolicy, PipelineError, convert_timestamp

CASES: list[tuple[str, str, str, GapPolicy, OverlapPolicy]] = [
    ("2026-01-15 10:00", "Europe/Berlin", "America/New_York", GapPolicy.REJECT, OverlapPolicy.REJECT),
    ("2026-12-31 23:30", "Europe/Berlin", "Asia/Tokyo", GapPolicy.REJECT, OverlapPolicy.REJECT),
    ("2026-03-29 02:30", "Europe/Berlin", "UTC", GapPolicy.REJECT, OverlapPolicy.REJECT),
    ("2026-03-29 02:30", "Europe/Berlin", "UTC", GapPolicy.SHIFT_FORWARD, OverlapPolicy.REJECT),
    ("2026-10-25 02:30", "Europe/Berlin", "UTC", GapPolicy.REJECT, OverlapPolicy.REJECT),
    ("2026-10-25 02:30", "Europe/Berlin", "UTC", GapPolicy.REJECT, OverlapPolicy.LATEST),
    ("2026-01-15 10:00", "Europe/Berlin", "Mars/Olympus_Mons", GapPolicy.REJECT, OverlapPolicy.REJECT),
    ("", "Europe/Berlin", "UTC", GapPolicy.REJECT, OverlapPolicy.REJECT),
]


def main() -> int:
    for timestamp, source, target, gap, overlap in CASES:
        print(f"{timestamp!r} {source} -> {target} (gap={gap.value}, overlap={overlap.value})")
        try:
            result = convert_timestamp(timestamp, source, target, gap_policy=gap, overlap_policy=overlap)
        except PipelineError as err:
            print(f"  FEHLER {type(err).__name__}: {err}")
        else:
            print(f"  UTC {result.instant_utc} | Ziel {result.target_local} "
                  f"({result.target_zone}, Tagesverschiebung {result.date_shift_days:+d})")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
