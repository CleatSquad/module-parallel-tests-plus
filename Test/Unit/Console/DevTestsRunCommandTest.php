<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Test\Unit\Console;

use CleatSquad\ParallelTestsPlus\Console\DevTestsRunCommand;
use CleatSquad\ParallelTestsPlus\Test\Unit\Fixture\FakeProcessRunner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests for the ParallelTestsPlus DevTestsRunCommand override.
 */
class DevTestsRunCommandTest extends TestCase
{
    private function createCommandTester(int $processExitCode = 0): array
    {
        $processRunner = new FakeProcessRunner($processExitCode);
        $command = new DevTestsRunCommand($processRunner);

        return [new CommandTester($command), $processRunner];
    }

    public function testInvalidTestType()
    {
        [$commandTester] = $this->createCommandTester();
        $commandTester->execute([DevTestsRunCommand::INPUT_ARG_TYPE => 'bad']);
        $this->assertStringContainsString('Invalid type: "bad"', $commandTester->getDisplay());
    }

    public function testParaTestCommandIsGenerated()
    {
        [$commandTester] = $this->createCommandTester(0);
        $commandTester->execute(
            [
                DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
                '-' . DevTestsRunCommand::INPUT_OPT_COMMAND_ARGUMENTS_SHORT => '--list-suites'
            ]
        );
        $this->assertStringContainsString(
            '--list-suites',
            $commandTester->getDisplay(),
            'Parameters should be passed to PHPUnit'
        );
        $this->assertStringContainsString(
            'PASSED (',
            $commandTester->getDisplay(),
            'PHPUnit runs should have passed'
        );
    }

    public function testProcessesOption()
    {
        [$commandTester] = $this->createCommandTester(0);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '8',
        ]);

        $this->assertStringContainsString(
            '--processes 8',
            $commandTester->getDisplay(),
            'Parallel process count must be injected'
        );
    }

    public function testRunnerOption()
    {
        [$commandTester] = $this->createCommandTester(0);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' .  DevTestsRunCommand::INPUT_ARG_RUNNER  => 'WrapperRunner'
        ]);

        $this->assertStringContainsString(
            '--runner \'WrapperRunner\'',
            $commandTester->getDisplay(),
            'Runner option must be passed to ParaTest'
        );
    }

    public function testPassArgumentsToPHPUnitNegative()
    {
        [$commandTester] = $this->createCommandTester(255);

        $commandTester->execute(
            [
                DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
                '-' . DevTestsRunCommand::INPUT_OPT_COMMAND_ARGUMENTS_SHORT => '--list-suites',
            ]
        );
        $this->assertStringContainsString(
            '--list-suites',
            $commandTester->getDisplay(),
            'Parameters should be passed to PHPUnit'
        );
        $this->assertStringContainsString(
            'FAILED - ',
            $commandTester->getDisplay(),
            'PHPUnit runs should have passed'
        );
    }

    public function testCommandDirectoryLogging()
    {
        [$commandTester] = $this->createCommandTester(0);
        $commandTester->execute([DevTestsRunCommand::INPUT_ARG_TYPE => 'unit']);

        $output = $commandTester->getDisplay();

        $this->assertMatchesRegularExpression(
            '#/dev/tests/.+?>#',
            $output,
            "The command should log the directory it is running in."
        );
    }

    public function testDefaultRunnerIsWrapperRunner()
    {
        [$commandTester] = $this->createCommandTester(0);
        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
        ]);
        $this->assertStringContainsString(
            "--runner 'WrapperRunner'",
            $commandTester->getDisplay()
        );
    }

    public function testProcessesCannotBeBelowOne()
    {
        [$commandTester] = $this->createCommandTester(0);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '0',
        ]);

        $this->assertStringContainsString(
            '--processes 1',
            $commandTester->getDisplay()
        );
    }

    public function testMissingTestDirectoryIsReportedAsFailure()
    {
        [$commandTester] = $this->createCommandTester(0);

        $dir = BP . '/dev/tests/unit';
        rename($dir, $dir . '.bak');

        try {
            $commandTester->execute([DevTestsRunCommand::INPUT_ARG_TYPE => 'unit']);

            $output = $commandTester->getDisplay();
            $this->assertStringContainsString(
                'Test directory not found',
                $output,
                'A missing test directory should be reported instead of chdir()-ing into it blindly'
            );
            $this->assertStringContainsString('FAILED - ', $output);
        } finally {
            rename($dir . '.bak', $dir);
        }
    }

    public function testDelegatesExecutionToProcessRunner()
    {
        [$commandTester, $processRunner] = $this->createCommandTester(0);

        $commandTester->execute([DevTestsRunCommand::INPUT_ARG_TYPE => 'unit']);

        $this->assertNotEmpty($processRunner->calls, 'The command must delegate execution to the ProcessRunnerInterface');
        foreach ($processRunner->calls as $call) {
            $this->assertStringContainsString('bin/paratest', $call['command']);
            $this->assertDirectoryExists($call['workingDirectory']);
        }
    }
}
