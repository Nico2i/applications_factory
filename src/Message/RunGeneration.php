<?php

namespace App\Message;

final readonly class RunGeneration
{
    public function __construct(public int $runId)
    {
    }
}
