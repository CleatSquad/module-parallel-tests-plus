<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Test\Unit\Fixture;

use CleatSquad\ParallelTestsPlus\Model\ProcessRunnerInterface;

/**
 * Test double recording every command it was asked to run, without spawning a real process.
 */
class FakeProcessRunner implements ProcessRunnerInterface
{
    /**
     * @var array<int, array{command: string[], workingDirectory: string}>
     */
    public array $calls = [];

    public function __construct(private readonly int $exitCode = 0)
    {
    }

    /**
     * @inheritdoc
     */
    public function run(array $command, string $workingDirectory): int
    {
        $this->calls[] = ['command' => $command, 'workingDirectory' => $workingDirectory];
        return $this->exitCode;
    }
}
