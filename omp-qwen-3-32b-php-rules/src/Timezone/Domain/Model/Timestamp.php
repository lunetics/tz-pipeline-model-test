<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Model;

/**
 * An instant: a moment on the time axis (core/time §Arten). The invariant
 * "valid moment" is carried by the DateTimeImmutable; the validation of
 * the outside-data string lives in ValidateInputStage, not in this VO.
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
     * The same instant in another zone — conversion, not shifting.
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
