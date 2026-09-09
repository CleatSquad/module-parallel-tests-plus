<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Test\Unit\Model;

use CleatSquad\ParallelTestsPlus\Model\SymfonyProcessRunner;
use PHPUnit\Framework\TestCase;

class SymfonyProcessRunnerTest extends TestCase
{
    public function testRunReturnsTheCommandExitCode(): void
    {
        $runner = new SymfonyProcessRunner();

        $exitCode = $runner->run([PHP_BINARY, '-r', 'exit(7);'], sys_get_temp_dir());

        $this->assertSame(7, $exitCode);
    }

    public function testRunExecutesInTheGivenWorkingDirectoryWithoutMutatingTheCallersCwd(): void
    {
        $originalDir = getcwd();
        $targetDir = sys_get_temp_dir();
        $capturedFile = tempnam(sys_get_temp_dir(), 'ptp_cwd_');

        $runner = new SymfonyProcessRunner();
        $exitCode = $runner->run(
            [PHP_BINARY, '-r', 'file_put_contents($argv[1], getcwd());', $capturedFile],
            $targetDir
        );

        $this->assertSame(0, $exitCode);
        $this->assertSame(realpath($targetDir), realpath(trim((string)file_get_contents($capturedFile))));
        $this->assertSame($originalDir, getcwd(), 'The caller\'s working directory must never be touched');

        unlink($capturedFile);
    }

    public function testArgumentsContainingShellMetacharactersAreNeverInterpretedByAShell(): void
    {
        // Proves the argv array is executed directly (execve-style), not via "sh -c <string>":
        // a shell would split this on ";" and run the second command too.
        $capturedFile = tempnam(sys_get_temp_dir(), 'ptp_injection_');
        $payload = 'safe-value; touch ' . escapeshellarg($capturedFile . '.injected');

        $runner = new SymfonyProcessRunner();
        $runner->run(
            [PHP_BINARY, '-r', 'file_put_contents($argv[1], $argv[2]);', $capturedFile, $payload],
            sys_get_temp_dir()
        );

        $this->assertSame($payload, file_get_contents($capturedFile), 'The payload must arrive as one literal argument');
        $this->assertFileDoesNotExist(
            $capturedFile . '.injected',
            'A shell must never have interpreted the ";" as a command separator'
        );

        unlink($capturedFile);
    }
}
