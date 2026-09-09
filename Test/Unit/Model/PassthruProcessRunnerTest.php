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

use CleatSquad\ParallelTestsPlus\Model\PassthruProcessRunner;
use PHPUnit\Framework\TestCase;

class PassthruProcessRunnerTest extends TestCase
{
    public function testRunReturnsTheCommandExitCode(): void
    {
        $runner = new PassthruProcessRunner();

        $exitCode = $runner->run('exit 7', sys_get_temp_dir());

        $this->assertSame(7, $exitCode);
    }

    public function testRunExecutesInTheGivenWorkingDirectoryAndRestoresTheOriginalOne(): void
    {
        $originalDir = getcwd();
        $targetDir = sys_get_temp_dir();
        $capturedFile = tempnam(sys_get_temp_dir(), 'ptp_cwd_');

        $runner = new PassthruProcessRunner();
        $exitCode = $runner->run('pwd > ' . escapeshellarg($capturedFile), $targetDir);

        $this->assertSame(0, $exitCode);
        $this->assertSame(realpath($targetDir), realpath(trim((string)file_get_contents($capturedFile))));
        $this->assertSame($originalDir, getcwd(), 'The process working directory must be restored after run()');

        unlink($capturedFile);
    }

    public function testWorkingDirectoryIsRestoredEvenWhenTheCommandFails(): void
    {
        $originalDir = getcwd();
        $runner = new PassthruProcessRunner();

        $runner->run('exit 1', sys_get_temp_dir());

        $this->assertSame($originalDir, getcwd());
    }
}
