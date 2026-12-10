<?php

declare(strict_types=1);

/**
 * Manual autoloader (no Composer, no dependencies).
 *
 * The order is the dependency order: interfaces and
 * base classes/enums before the types that derive from or implement them.
 */

require __DIR__ . '/Stage.php';

require __DIR__ . '/Exception/PipelineException.php';
require __DIR__ . '/Exception/InvalidStageInputException.php';
require __DIR__ . '/Exception/EmptyTimestampException.php';
require __DIR__ . '/Exception/InvalidTimezoneException.php';
require __DIR__ . '/Exception/UnparseableTimestampException.php';
require __DIR__ . '/Exception/ResultValidationException.php';
require __DIR__ . '/Exception/InstantMismatchException.php';
require __DIR__ . '/Exception/InvalidFormatException.php';

require __DIR__ . '/Dst/WallClockOccurrence.php';
require __DIR__ . '/Dst/DstInspector.php';

require __DIR__ . '/ValueObject/TimestampInput.php';
require __DIR__ . '/ValueObject/Timestamp.php';
require __DIR__ . '/ValueObject/ConversionResult.php';
require __DIR__ . '/ValueObject/ValidatedConversion.php';
require __DIR__ . '/ValueObject/ConversionReport.php';

require __DIR__ . '/Stage/ParseTimestampStage.php';
require __DIR__ . '/Stage/ZoneConversionStage.php';
require __DIR__ . '/Stage/ResultValidationStage.php';
require __DIR__ . '/Stage/FormattingStage.php';

require __DIR__ . '/StagePipeline.php';
require __DIR__ . '/TimestampPipeline.php';
