<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Model\DbIsolation;

use RuntimeException;

/**
 * @inheritdoc
 *
 * Magento's integration test bootstrap installs a fresh application into whatever database
 * install-config-mysql.php points to, the first time it runs against it, and resolves that file's
 * path from the TESTS_INSTALL_CONFIG_FILE setting (a PHP constant Magento's own
 * dev/tests/integration/framework/bootstrap.php reads via Magento\TestFramework\Bootstrap\Settings)
 * - relative to the dev/tests/integration directory.
 *
 * This manager exploits both facts without ever touching install-config-mysql.php itself:
 * - it provisions one empty database per worker ("<db-name>_<worker>");
 * - it writes one install-config-mysql_<worker>.php per worker (a plain copy of the base config
 *   with db-name suffixed) plus a small bootstrap wrapper, all under a directory unique to this
 *   run (dev/tests/integration/.parallel-tests-plus-runs/<runId>/);
 * - that wrapper defines TESTS_INSTALL_CONFIG_FILE from ParaTest's per-worker TEST_TOKEN env var
 *   before requiring the real bootstrap.php, so each worker's Magento bootstrap installs into its
 *   own database - the same mechanism Magento uses for the single shared database today, just
 *   pointed at a worker-specific file instead of the canonical one.
 *
 * Every artifact is additive and run-scoped: nothing shared is ever modified, so there is no
 * backup/restore, no race with a concurrent run, and an interrupted run (SIGKILL, OOM) leaves only
 * an inert leftover directory - never a corrupted shared file blocking subsequent runs.
 */
class IntegrationDbIsolationManager implements DbIsolationManagerInterface
{
    private const TOKEN_ENV_VAR = 'TEST_TOKEN';
    private const RUNS_DIRECTORY = '.parallel-tests-plus-runs';
    private const ISOLATED_TYPES = ['integration', 'integration-integrity'];

    private ?string $runDirectory = null;

    private ?string $bootstrapOverridePath = null;

    public function __construct(private readonly DatabaseProvisionerInterface $provisioner)
    {
    }

    /**
     * @inheritdoc
     */
    public function isApplicable(array $runCommandKeys, int $processes): bool
    {
        return $processes > 1 && array_intersect(self::ISOLATED_TYPES, $runCommandKeys) !== [];
    }

    /**
     * @inheritdoc
     */
    public function prepare(string $baseConfigPath, int $processes): void
    {
        if (!is_file($baseConfigPath)) {
            // No install-config-mysql.php: the integration suite runs against an
            // already-installed application, there is nothing for us to isolate.
            return;
        }

        $baseConfig = require $baseConfigPath;
        $baseDbName = is_array($baseConfig) ? ($baseConfig['db-name'] ?? null) : null;
        if (!is_array($baseConfig) || !$baseDbName) {
            return;
        }

        $databaseNames = [];
        for ($token = 1; $token <= $processes; $token++) {
            $databaseNames[] = $baseDbName . '_' . $token;
        }

        $this->provisioner->ensureDatabasesExist(
            (string)($baseConfig['db-host'] ?? 'localhost'),
            (string)($baseConfig['db-user'] ?? 'root'),
            (string)($baseConfig['db-password'] ?? ''),
            $databaseNames
        );

        $integrationDir = dirname($baseConfigPath, 2);
        $runId = bin2hex(random_bytes(8));
        $runDirectory = $integrationDir . '/' . self::RUNS_DIRECTORY . '/' . $runId;
        if (!mkdir($runDirectory, 0700, true) && !is_dir($runDirectory)) {
            throw new RuntimeException('Could not create isolation run directory: ' . $runDirectory);
        }

        foreach ($databaseNames as $token => $databaseName) {
            $workerConfig = $baseConfig;
            $workerConfig['db-name'] = $databaseName;
            file_put_contents(
                $runDirectory . '/install-config-mysql_' . ($token + 1) . '.php',
                "<?php\nreturn " . var_export($workerConfig, true) . ";\n"
            );
        }

        $bootstrapPath = $runDirectory . '/bootstrap.php';
        file_put_contents($bootstrapPath, $this->generateBootstrapWrapper(
            self::RUNS_DIRECTORY . '/' . $runId,
            $integrationDir . '/framework/bootstrap.php'
        ));

        $this->runDirectory = $runDirectory;
        $this->bootstrapOverridePath = $bootstrapPath;
    }

    /**
     * @inheritdoc
     */
    public function getBootstrapOverridePath(): ?string
    {
        return $this->bootstrapOverridePath;
    }

    /**
     * @inheritdoc
     */
    public function cleanup(): void
    {
        if ($this->runDirectory === null) {
            return;
        }
        $runDirectory = $this->runDirectory;
        $this->runDirectory = null;
        $this->bootstrapOverridePath = null;

        $this->removeDirectoryRecursively($runDirectory);
    }

    private function generateBootstrapWrapper(string $relativeRunDirectory, string $realBootstrapPath): string
    {
        return "<?php\n\n"
            . "/**\n"
            . " * Generated by CleatSquad_ParallelTestsPlus (--isolate-db) for one test run.\n"
            . " * Safe to delete - it is additive and run-scoped, never referenced outside a run\n"
            . " * explicitly pointed at it via --bootstrap.\n"
            . " */\n"
            . '$token = getenv(' . var_export(self::TOKEN_ENV_VAR, true) . ");\n"
            . "\$suffix = (\$token !== false && \$token !== '') ? \$token : '1';\n"
            . 'define(\'TESTS_INSTALL_CONFIG_FILE\', '
                . var_export($relativeRunDirectory, true) . " . '/install-config-mysql_' . \$suffix . '.php');\n"
            . 'require ' . var_export($realBootstrapPath, true) . ";\n";
    }

    private function removeDirectoryRecursively(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $items = scandir($directory);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectoryRecursively($path);
            } else {
                unlink($path);
            }
        }
        rmdir($directory);
    }
}
