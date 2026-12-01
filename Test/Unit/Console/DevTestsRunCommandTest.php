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
use CleatSquad\ParallelTestsPlus\Test\Unit\Fixture\FakeDbIsolationManager;
use CleatSquad\ParallelTestsPlus\Test\Unit\Fixture\FakeParatestCompatibilityChecker;
use CleatSquad\ParallelTestsPlus\Test\Unit\Fixture\FakeProcessRunner;
use Magento\Developer\Console\Command\DevTestsRunCommand as OriginalCommand;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests for the ParallelTestsPlus DevTestsRunCommand override.
 */
class DevTestsRunCommandTest extends TestCase
{
    private function createCommandTester(
        int $processExitCode = 0,
        ?FakeDbIsolationManager $dbIsolationManager = null,
        ?FakeParatestCompatibilityChecker $compatibilityChecker = null
    ): array {
        $processRunner = new FakeProcessRunner($processExitCode);
        $dbIsolationManager ??= new FakeDbIsolationManager();
        $compatibilityChecker ??= new FakeParatestCompatibilityChecker();
        $command = new DevTestsRunCommand($processRunner, $dbIsolationManager, $compatibilityChecker);

        return [new CommandTester($command), $processRunner, $dbIsolationManager];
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
        [$commandTester, $processRunner] = $this->createCommandTester(0);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '8',
        ]);

        $this->assertContainsCommandTokens(['--processes', '8'], $processRunner);
    }

    public function testRunnerOption()
    {
        [$commandTester, $processRunner] = $this->createCommandTester(0);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' .  DevTestsRunCommand::INPUT_ARG_RUNNER  => 'WrapperRunner'
        ]);

        $this->assertContainsCommandTokens(['--runner', 'WrapperRunner'], $processRunner);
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
        [$commandTester, $processRunner] = $this->createCommandTester(0);
        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
        ]);
        $this->assertContainsCommandTokens(['--runner', 'WrapperRunner'], $processRunner);
    }

    public function testProcessesCannotBeBelowOne()
    {
        [$commandTester, $processRunner] = $this->createCommandTester(0);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '0',
        ]);

        $this->assertContainsCommandTokens(['--processes', '1'], $processRunner);
    }

    /**
     * Assert that some call recorded by $processRunner contains $tokens as a contiguous,
     * ordered sub-sequence of its argv command array.
     */
    private function assertContainsCommandTokens(array $tokens, FakeProcessRunner $processRunner): void
    {
        $tokenCount = count($tokens);
        foreach ($processRunner->calls as $call) {
            $command = $call['command'];
            for ($i = 0, $max = count($command) - $tokenCount; $i <= $max; $i++) {
                if (array_slice($command, $i, $tokenCount) === $tokens) {
                    $this->addToAssertionCount(1);
                    return;
                }
            }
        }
        $this->fail(
            'Expected argv tokens ' . implode(' ', $tokens) . ' not found in any recorded command: '
            . json_encode(array_column($processRunner->calls, 'command'))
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
            $this->assertIsArray($call['command'], 'The command must be an argv array, not a shell string');
            $this->assertStringContainsString('bin/paratest', implode(' ', $call['command']));
            $this->assertDirectoryExists($call['workingDirectory']);
        }
    }

    public function testIsolateDbFlagIsIgnoredWithoutMultipleProcesses()
    {
        $dbIsolationManager = new FakeDbIsolationManager(applicable: true);
        [$commandTester] = $this->createCommandTester(0, $dbIsolationManager);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' . DevTestsRunCommand::INPUT_OPT_ISOLATE_DB => true,
        ]);

        $this->assertFalse(
            $dbIsolationManager->prepared,
            'DB isolation must not run with a single process, regardless of --isolate-db'
        );
    }

    public function testIsolateDbFlagIgnoredWithoutTheFlag()
    {
        $dbIsolationManager = new FakeDbIsolationManager(applicable: true);
        [$commandTester] = $this->createCommandTester(0, $dbIsolationManager);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'integration',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '4',
        ]);

        $this->assertFalse(
            $dbIsolationManager->prepared,
            'DB isolation must only run when --isolate-db is explicitly passed'
        );
    }

    public function testIsolateDbPreparesAndCleansUpAroundTheRun()
    {
        $dbIsolationManager = new FakeDbIsolationManager(applicable: true);
        [$commandTester] = $this->createCommandTester(0, $dbIsolationManager);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'integration',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '4',
            '--' . DevTestsRunCommand::INPUT_OPT_ISOLATE_DB => true,
        ]);

        $this->assertTrue($dbIsolationManager->prepared);
        $this->assertTrue($dbIsolationManager->cleanedUp);
        $this->assertSame(4, $dbIsolationManager->lastPrepareArgs['processes']);
        $this->assertStringContainsString(
            'install-config-mysql.php',
            $dbIsolationManager->lastPrepareArgs['configPath']
        );
    }

    public function testIsolateDbCleansUpEvenWhenTestsFail()
    {
        $dbIsolationManager = new FakeDbIsolationManager(applicable: true);
        [$commandTester] = $this->createCommandTester(255, $dbIsolationManager);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'integration',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '4',
            '--' . DevTestsRunCommand::INPUT_OPT_ISOLATE_DB => true,
        ]);

        $this->assertTrue($dbIsolationManager->cleanedUp, 'Cleanup must run even when the test suite fails');
    }

    public function testIsolateDbNotApplicableForNonIntegrationTypes()
    {
        $dbIsolationManager = new FakeDbIsolationManager(applicable: false);
        [$commandTester] = $this->createCommandTester(0, $dbIsolationManager);

        $commandTester->execute([
            DevTestsRunCommand::INPUT_ARG_TYPE => 'unit',
            '--' . DevTestsRunCommand::INPUT_ARG_PROCESSES => '4',
            '--' . DevTestsRunCommand::INPUT_OPT_ISOLATE_DB => true,
        ]);

        $this->assertFalse($dbIsolationManager->prepared);
        $this->assertFalse($dbIsolationManager->cleanedUp);
    }

    public function testTestSuiteMappingIsMirroredFromTheCoreCommandRatherThanDuplicated()
    {
        $command = new DevTestsRunCommand(
            new FakeProcessRunner(),
            new FakeDbIsolationManager(),
            new FakeParatestCompatibilityChecker()
        );
        // configure() runs parent::configure() (which populates the core's own private
        // $commands/$types via its setupTestInfo()) before mirroring them onto this instance.
        (new CommandTester($command))->execute([DevTestsRunCommand::INPUT_ARG_TYPE => 'bad']);

        $coreCommands = $this->readCoreProperty($command, 'commands');
        $coreTypes = $this->readCoreProperty($command, 'types');
        $ownCommands = $this->readOwnProperty($command, 'commands');
        $ownTypes = $this->readOwnProperty($command, 'types');

        $this->assertSame(
            $coreCommands,
            $ownCommands,
            'The command must mirror the core suite mapping, not a hand-copied duplicate'
        );
        $this->assertSame($coreTypes, $ownTypes);
    }

    private function readCoreProperty(DevTestsRunCommand $command, string $propertyName): array
    {
        $property = new ReflectionProperty(OriginalCommand::class, $propertyName);
        $property->setAccessible(true);
        return $property->getValue($command);
    }

    private function readOwnProperty(DevTestsRunCommand $command, string $propertyName): array
    {
        $property = new ReflectionProperty(DevTestsRunCommand::class, $propertyName);
        $property->setAccessible(true);
        return $property->getValue($command);
    }

    public function testCompatibilityWarningIsSurfacedWhenReported()
    {
        $compatibilityChecker = new FakeParatestCompatibilityChecker('paratest/phpunit mismatch detected');
        [$commandTester] = $this->createCommandTester(0, null, $compatibilityChecker);

        $commandTester->execute([DevTestsRunCommand::INPUT_ARG_TYPE => 'unit']);

        $this->assertStringContainsString(
            'paratest/phpunit mismatch detected',
            $commandTester->getDisplay()
        );
    }

    public function testNoCompatibilityWarningIsPrintedWhenVersionsAreFine()
    {
        [$commandTester] = $this->createCommandTester(0, null, new FakeParatestCompatibilityChecker(null));

        $commandTester->execute([DevTestsRunCommand::INPUT_ARG_TYPE => 'unit']);

        $this->assertStringNotContainsString('Warning:', $commandTester->getDisplay());
    }
}
