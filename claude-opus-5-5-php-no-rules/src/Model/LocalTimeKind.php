<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/** Result of resolving a local time; carried through to the output. */
enum LocalTimeKind: string
{
    /** The local time exists exactly once. */
    case Unique = 'unique';
    /** Ambiguous; the policy chose the earlier instant. */
    case AmbiguousEarlier = 'ambiguous-earlier';
    /** Ambiguous; the policy chose the later instant. */
    case AmbiguousLater = 'ambiguous-later';

    public function isAmbiguous(): bool
    {
        return $this !== self::Unique;
    }
}
