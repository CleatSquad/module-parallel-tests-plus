<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Console;

use CleatSquad\ParallelTestsPlus\Model\DbIsolation\DbIsolationManagerInterface;
use CleatSquad\ParallelTestsPlus\Model\ParatestCompatibilityCheckerInterface;
use CleatSquad\ParallelTestsPlus\Model\ProcessRunnerInterface;
use CleatSquad\ParallelTestsPlus\Model\ShellArgumentTokenizer;
use Magento\Developer\Console\Command\DevTestsRunCommand as OriginalCommand;
use Magento\Framework\Console\Cli;
use ReflectionException;
use ReflectionProperty;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Override of Magento's dev:tests:run command to enable ParaTest.
 */
class DevTestsRunCommand extends OriginalCommand
{
    /**
     * Last-resort copy of Magento\Developer\Console\Command\DevTestsRunCommand::$commands,
     * used only if that private property can no longer be read via reflection (i.e. Magento
     * renamed or restructured it in a way {@see mirrorCoreTestInfo()} doesn't recognize).
     * Not kept in sync automatically - if this fallback is ever hit, treat it as a compatibility
     * bug and update it to match the new Magento version.
     *
     * @var array
     */
    private const FALLBACK_COMMANDS = [
        'unit'                  => ['../tests/unit', ''],
        'unit-static'           => ['../tests/static/framework/tests/unit', ''],
        'unit-integration'      => ['../tests/integration/framework/tests/unit', ''],
        'integration'           => ['../tests/integration', ''],
        'integration-integrity' => ['../tests/integration', ' testsuite/Magento/Test/Integrity'],
        'static-default'        => ['../tests/static', ''],
        'static-legacy'         => ['../tests/static', ' testsuite/Magento/Test/Legacy'],
        'static-integration-js' => ['../tests/static', ' testsuite/Magento/Test/Js/Exemplar'],
    ];

    /**
     * Last-resort copy of Magento\Developer\Console\Command\DevTestsRunCommand::$types.
     * See {@see self::FALLBACK_COMMANDS}.
     *
     * @var array
     */
    private const FALLBACK_TYPES = [
        'all'             => [
            'unit',
            'unit-static',
            'unit-integration',
            'integration',
            'integration-integrity',
            'static-default',
            'static-legacy',
            'static-integration-js',
        ],
        'unit'            => ['unit', 'unit-static', 'unit-integration'],
        'integration'     => ['integration'],
        'integration-all' => ['integration', 'integration-integrity'],
        'static'          => ['static-default'],
        'static-all'      => ['static-default', 'static-legacy', 'static-integration-js'],
        'integrity'       => ['static-default', 'static-legacy', 'integration-integrity'],
        'legacy'          => ['static-legacy'],
        'default'         => [
            'unit',
            'unit-static',
            'unit-integration',
            'integration',
            'static-default',
        ],
    ];

    /**
     * Maps phpunit test names to directory and target name.
     * Mirrored from the core command at configure() time; see {@see mirrorCoreTestInfo()}.
     *
     * @var array
     */
    protected array $commands = [];

    /**
     * Maps types (from user input) to phpunit test names.
     * Mirrored from the core command at configure() time; see {@see mirrorCoreTestInfo()}.
     *
     * @var array
     */
    protected array $types = [];

    /**
     * input processes parameter
     */
    public const INPUT_ARG_PROCESSES = 'processes';

    /**
     * input runner parameter
     */
    public const INPUT_ARG_RUNNER = 'runner';

    /**
     * input isolate-db flag
     */
    public const INPUT_OPT_ISOLATE_DB = 'isolate-db';

    private ProcessRunnerInterface $processRunner;

    private DbIsolationManagerInterface $dbIsolationManager;

    private ParatestCompatibilityCheckerInterface $compatibilityChecker;

    private ShellArgumentTokenizer $argumentTokenizer;

    /**
     * Set by {@see mirrorCoreTestInfo()} if it had to fall back to a static, potentially stale
     * copy of the core's test suite mapping. Surfaced as a loud warning in execute() instead of
     * silently running with data that may no longer match the installed Magento version.
     */
    private ?string $fallbackTestInfoReason = null;

    /**
     * All three collaborators are required (no nullable-with-default-new fallback): Magento's
     * ObjectManager only resolves a constructor parameter through its <preference> configuration
     * when the parameter is required (see Magento\Framework\ObjectManager\Factory\AbstractFactory
     * ::getResolvedArgument() - a parameter with a literal default, even `null`, is treated as
     * "not required" and the default is used as-is, bypassing DI entirely). A nullable/optional
     * typed parameter here would silently make every <preference> declared for these interfaces
     * in di.xml dead code for any project trying to override them.
     *
     * @param ProcessRunnerInterface $processRunner
     * @param DbIsolationManagerInterface $dbIsolationManager
     * @param ParatestCompatibilityCheckerInterface $compatibilityChecker
     * @param string|null $name Symfony Command's own name override - not a DI-resolved service.
     */
    public function __construct(
        ProcessRunnerInterface $processRunner,
        DbIsolationManagerInterface $dbIsolationManager,
        ParatestCompatibilityCheckerInterface $compatibilityChecker,
        ?string $name = null
    ) {
        $this->processRunner = $processRunner;
        $this->dbIsolationManager = $dbIsolationManager;
        $this->compatibilityChecker = $compatibilityChecker;
        // A stateless, pure text-splitting helper, not a pluggable service - no DI preference
        // concern applies to it (see the constructor doc above re: why the other three are not
        // instantiated this way).
        $this->argumentTokenizer = new ShellArgumentTokenizer();
        parent::__construct($name);
    }

    /**
     * {@inheritdoc}
     */
    protected function configure()
    {
        parent::configure();
        $this->mirrorCoreTestInfo();

        $this->addOption(
            self::INPUT_ARG_PROCESSES,
            'p',
            InputOption::VALUE_OPTIONAL,
            'Number of ParaTest worker processes.',
            1
        );

        $this->addOption(
            self::INPUT_ARG_RUNNER,
            'r',
            InputOption::VALUE_OPTIONAL,
            'ParaTest runner (WrapperRunner recommended).',
            'WrapperRunner'
        );

        $this->addOption(
            self::INPUT_OPT_ISOLATE_DB,
            null,
            InputOption::VALUE_NONE,
            'Provision one isolated MySQL database per ParaTest worker for the integration suite '
            . '(requires --processes > 1). Databases are created as "<db-name>_<worker>" '
            . '(CREATE DATABASE IF NOT EXISTS - existing databases are never modified or dropped). '
            . 'install-config-mysql.php is backed up and restored automatically after the run.'
        );
    }

    /**
     * Execute Paratest instead of PHPUnit.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int Non-zero if invalid type, 0 otherwise
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /* Validate type argument is valid */
        $processes = max(1, (int)$input->getOption(self::INPUT_ARG_PROCESSES));
        $runner = (string)($input->getOption(self::INPUT_ARG_RUNNER) ?: 'WrapperRunner');
        $type = (string)$input->getArgument(self::INPUT_ARG_TYPE);
        if (!isset($this->types[$type])) {
            $output->writeln(
                'Invalid type: "' . $type . '". Available types: ' . implode(', ', array_keys($this->types))
            );
            return Cli::RETURN_FAILURE;
        }

        if ($this->fallbackTestInfoReason !== null) {
            $output->writeln(sprintf(
                '<error>Warning: could not read the core test suite mapping (%s). Falling back to a '
                . 'static copy that may not include suites added by your installed Magento version - '
                . 'please report this as a compatibility issue.</error>',
                $this->fallbackTestInfoReason
            ));
        }

        $compatibilityWarning = $this->compatibilityChecker->check();
        if ($compatibilityWarning !== null) {
            $output->writeln('<comment>Warning: ' . $compatibilityWarning . '</comment>');
        }

        $vendorDir = require BP . '/app/etc/vendor_path.php';

        $failures = [];
        $runCommands = $this->types[$type];

        $isolateDb = (bool)$input->getOption(self::INPUT_OPT_ISOLATE_DB);
        $dbIsolationActive = $isolateDb && $this->dbIsolationManager->isApplicable($runCommands, $processes);
        if ($dbIsolationActive) {
            $configPath = BP . '/dev/tests/integration/etc/install-config-mysql.php';
            $output->writeln(sprintf(
                '<info>Provisioning %d isolated integration test database(s)...</info>',
                $processes
            ));
            $this->dbIsolationManager->prepare($configPath, $processes);
        }
        $bootstrapOverride = $dbIsolationActive ? $this->dbIsolationManager->getBootstrapOverridePath() : null;

        try {
            foreach ($runCommands as $key) {
                [$dir, $options] = $this->commands[$key];
                $dirName = realpath(BP . '/dev/tests/' . $dir);
                if ($dirName === false) {
                    $output->writeln('<error>Test directory not found: ' . BP . '/dev/tests/' . $dir . '</error>');
                    $failures[] = 'missing directory: ' . $dir;
                    continue;
                }
                // Build the ParaTest command as an argv array - it is executed directly (never
                // through a shell), so shell metacharacters in --arguments are never interpreted.
                $command = [
                    PHP_BINARY,
                    BP . '/' . $vendorDir . '/bin/paratest',
                    '--runner',
                    $runner,
                    '--processes',
                    (string)$processes,
                ];
                if ($bootstrapOverride !== null && $this->dbIsolationManager->isApplicable([$key], $processes)) {
                    $command[] = '--bootstrap=' . $bootstrapOverride;
                }
                if ($options) {
                    $command = array_merge($command, $this->argumentTokenizer->tokenize($options));
                }
                $commandArguments = $input->getOption(self::INPUT_OPT_COMMAND_ARGUMENTS);
                if (!empty($commandArguments)) {
                    $command = array_merge($command, $this->argumentTokenizer->tokenize($commandArguments));
                }
                $this->logCommand($output, $dirName, $command);
                $returnVal = $this->processRunner->run($command, $dirName);
                if ($returnVal !== 0) {
                    $failures[] = $this->formatCommandForDisplay($command);
                }
            }
        } finally {
            if ($dbIsolationActive) {
                $this->dbIsolationManager->cleanup();
            }
        }
        return $this->renderResult($output, $failures, count($runCommands));
    }

    /**
     * Display formatted command block.
     *
     * @param string[] $command
     */
    private function logCommand(OutputInterface $output, string $dirName, array $command): void
    {
        $message = $dirName . '> ' . $this->formatCommandForDisplay($command);
        $output->writeln(['', str_pad("---- {$message} ", 70, '-'), '']);
    }

    /**
     * Render an argv array as a shell-quoted string, for display only - the command itself is
     * always executed as an argv array, never through a shell.
     *
     * @param string[] $command
     */
    private function formatCommandForDisplay(array $command): string
    {
        return implode(' ', array_map('escapeshellarg', $command));
    }

    /**
     * Print command execution summary.
     */
    private function renderResult(OutputInterface $output, array $failures, int $total): int
    {
        $output->writeln(str_repeat('-', 70));
        if ($failures !== []) {
            $output->writeln(sprintf("FAILED - %d of %d failed:", count($failures), $total));
            foreach ($failures as $message) {
                $output->writeln(" - $message");
            }
            return Cli::RETURN_FAILURE;
        }

        $output->writeln("PASSED ($total)");
        return Cli::RETURN_SUCCESS;
    }

    /**
     * Read the core command's $commands/$types instead of duplicating them.
     *
     * Magento\Developer\Console\Command\DevTestsRunCommand::setupTestInfo() has already run by
     * now (called from parent::configure()) and populated its own private $commands/$types on
     * this same instance. Reading them via reflection - rather than keeping a hand-copied
     * duplicate - means this command automatically follows any change the core makes to its test
     * suite mapping (new suite, changed path, ...), instead of silently going stale.
     *
     * Falls back to a last-resort static copy only if the core property can no longer be found,
     * i.e. Magento restructured the command in a way this reflection no longer recognizes.
     */
    private function mirrorCoreTestInfo(): void
    {
        try {
            $this->commands = $this->readCoreProperty('commands');
            $this->types = $this->readCoreProperty('types');
        } catch (ReflectionException $exception) {
            $this->commands = self::FALLBACK_COMMANDS;
            $this->types = self::FALLBACK_TYPES;
            $this->fallbackTestInfoReason = $exception->getMessage();
        }
    }

    /**
     * @return array
     * @throws ReflectionException If the property doesn't exist or isn't a populated array.
     */
    private function readCoreProperty(string $propertyName): array
    {
        $property = new ReflectionProperty(OriginalCommand::class, $propertyName);
        $property->setAccessible(true);
        $value = $property->getValue($this);
        if (!is_array($value) || $value === []) {
            throw new ReflectionException(
                sprintf('%s::$%s is not a populated array', OriginalCommand::class, $propertyName)
            );
        }
        return $value;
    }
}
