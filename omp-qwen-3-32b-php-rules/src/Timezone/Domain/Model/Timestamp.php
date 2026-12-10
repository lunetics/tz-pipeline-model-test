<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Model;

/**
 * Ein instant: ein Moment auf der Zeitachse (core/time §Arten). Die Invariante
 * „gültiger Moment" trägt der DateTimeImmutable; die Validierung des
 * Außendaten-Strings lebt in ValidateInputStage, nicht in diesem VO.
 */
final readonly class Timestamp
{
    private function __construct(private \DateTimeImmutable $instant)
    {
    }

    public static function fromDateTime(\DateTimeImmutable $instant): self
    {
        return new self($instant);
    }

    /**
     * Derselbe instant in einer anderen Zone — Umformen, nicht Verschieben.
     */
    public function inZone(\DateTimeZone $zone): self
    {
        return new self($this->instant->setTimezone($zone));
    }

    public function getTimestamp(): int
    {
        return $this->instant->getTimestamp();
    }

    public function zoneName(): string
    {
        return $this->instant->getTimezone()->getName();
    }

    public function format(string $format): string
    {
        return $this->instant->format($format);
    }

    public function equals(self $other): bool
    {
        return $this->instant->getTimestamp() === $other->instant->getTimestamp();
    }

    public function toString(): string
    {
        return $this->instant->format('Y-m-d\TH:i:sP');
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
