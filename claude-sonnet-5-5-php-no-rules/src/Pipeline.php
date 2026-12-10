<?php

declare(strict_types=1);

namespace TzPipeline;

final class Pipeline
{
    /** @var list<Stage> */
    private array $stages;

    public function __construct(Stage ...$stages)
    {
        $this->stages = array_values($stages);
    }

    public static function standard(): self
    {
        return new self(
            new ValidateInputStage(new LocalTimeResolver()),
            new ConvertZoneStage(),
            new VerifyResultStage(),
            new FormatOutputStage(),
        );
    }

    /** @throws PipelineException */
    public function run(object $input): object
    {
        foreach ($this->stages as $stage) {
            $stage->validate($input);
            $input = $stage->process($input);
        }
        return $input;
    }

    public function convert(string $timestamp, string $from, string $to): ConversionResult
    {
        $result = $this->run(new RawRequest($timestamp, $from, $to));
        assert($result instanceof ConversionResult);
        return $result;
    }
}
