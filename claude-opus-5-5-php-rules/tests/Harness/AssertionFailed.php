<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/** Eine Erwartung ist nicht erfüllt; der Runner wertet nur diese Klasse als Fehlschlag, alles andere als Error. */
final class AssertionFailed extends \RuntimeException {}
