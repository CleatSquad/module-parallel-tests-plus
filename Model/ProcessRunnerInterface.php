<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Model;

/**
 * Runs a command in a given working directory.
 */
interface ProcessRunnerInterface
{
    /**
     * Run $command with $workingDirectory as the process working directory.
     *
     * $command is an argv array (executable followed by its arguments), executed directly -
     * never through a shell - so its elements never need shell-escaping and are never subject to
     * shell metacharacter interpretation.
     *
     * @param string[] $command
     * @param string $workingDirectory
     * @return int The command's exit code.
     */
    public function run(array $command, string $workingDirectory): int;
}
