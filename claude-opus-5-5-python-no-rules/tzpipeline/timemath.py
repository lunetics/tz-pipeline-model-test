"""Kleine, reine Hilfsfunktionen rund um ``datetime``/``zoneinfo``.

Bewusst ohne Abhängigkeit zu anderen Modulen des Pakets, damit Fehler- und
Stufenmodule sie gefahrlos importieren können.
"""

from datetime import UTC, datetime, timedelta
from zoneinfo import ZoneInfo

_ONE_SECOND = timedelta(seconds=1)
_ONE_MICROSECOND = timedelta(microseconds=1)


def format_utc_offset(offset: timedelta) -> str:
    """Formatiert einen UTC-Offset als ``±HH:MM`` (``±HH:MM:SS`` bei Sekundenanteil).

    Sekundengenaue Offsets kommen bei historischen Ortszeiten (LMT) vor,
    z. B. Europe/Berlin vor 1893 mit +00:53:28.
    """
    sign = "-" if offset < timedelta(0) else "+"
    total_seconds = abs(offset) // _ONE_SECOND
    hours, remainder = divmod(total_seconds, 3600)
    minutes, seconds = divmod(remainder, 60)
    text = f"{sign}{hours:02d}:{minutes:02d}"
    if seconds:
        text += f":{seconds:02d}"
    return text


def is_aware(moment: datetime) -> bool:
    """True, wenn ``moment`` einen eindeutigen UTC-Offset besitzt."""
    return moment.tzinfo is not None and moment.utcoffset() is not None


def utc_offset_of(moment: datetime) -> timedelta:
    """UTC-Offset eines zonenbehafteten Zeitpunkts.

    Raises:
        ValueError: wenn ``moment`` naiv ist.
    """
    offset = moment.utcoffset()
    if offset is None:
        raise ValueError("utc_offset_of erwartet einen zonenbehafteten Zeitpunkt")
    return offset


def zone_of(moment: datetime) -> ZoneInfo | None:
    """Liefert die ZoneInfo eines Zeitpunkts oder None bei anderem/fehlendem tzinfo."""
    tzinfo = moment.tzinfo
    return tzinfo if isinstance(tzinfo, ZoneInfo) else None


def utc_epoch_microseconds(moment: datetime) -> int:
    """Zeitpunkt als Mikrosekunden seit 0001-01-01T00:00Z.

    Rechnet ausschließlich mit ``timedelta`` und kann daher – anders als
    ``astimezone(UTC)`` – an den Grenzen des datetime-Bereichs nicht
    überlaufen. Geeignet für Zeitpunkt-Vergleiche über Zonen hinweg.

    Raises:
        ValueError: wenn ``moment`` naiv ist.
    """
    wall_since_epoch = moment.replace(tzinfo=None) - datetime.min
    return (wall_since_epoch - utc_offset_of(moment)) // _ONE_MICROSECOND


def round_trips(moment: datetime) -> bool:
    """True, wenn ``moment`` eine real existierende, kanonische Ortszeit ist.

    Der Zeitpunkt wird nach UTC und zurück in seine eigene Zone gerechnet.
    Stimmen Wanduhrzeit und ``fold`` danach nicht überein, lag die Ortszeit
    in einer Zeitumstellungslücke oder trug ein unpassendes ``fold``.

    Raises:
        OverflowError: wenn die UTC-Darstellung außerhalb des datetime-Bereichs liegt.
    """
    zone = moment.tzinfo
    if zone is None:
        raise ValueError("round_trips erwartet einen zonenbehafteten Zeitpunkt")
    back = moment.astimezone(UTC).astimezone(zone)
    return back.replace(tzinfo=None) == moment.replace(tzinfo=None) and back.fold == moment.fold
