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

use Symfony\Component\Process\Process;

/**
 * Default {@see ProcessRunnerInterface} implementation: runs the given argv array directly via
 * Symfony\Component\Process\Process (never through a shell - see {@see ShellArgumentTokenizer}),
 * streaming its output live, the way passthru() did.
 *
 * The working directory is passed as Process's own $cwd argument, so - unlike the previous
 * passthru()-based implementation - this never calls PHP's own chdir(): the running command's
 * working directory is never mutated, not even temporarily.
 */
class SymfonyProcessRunner implements ProcessRunnerInterface
{
    /**
     * @inheritdoc
     */
    public function run(array $command, string $workingDirectory): int
    {
        $process = new Process($command, $workingDirectory);
        $process->setTimeout(null);

        if (Process::isTtySupported()) {
            $process->setTty(true);
            $process->run();
        } else {
            // No TTY (e.g. CI): stream output live instead of buffering it until completion.
            $process->run(static function (string $type, string $buffer): void {
                fwrite($type === Process::ERR ? STDERR : STDOUT, $buffer);
            });
        }

        return $process->getExitCode() ?? 1;
    }
}
