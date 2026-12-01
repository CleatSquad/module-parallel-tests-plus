<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Test\Unit\Model\DbIsolation;

use CleatSquad\ParallelTestsPlus\Model\DbIsolation\IntegrationDbIsolationManager;
use CleatSquad\ParallelTestsPlus\Test\Unit\Fixture\FakeDatabaseProvisioner;
use PHPUnit\Framework\TestCase;

class IntegrationDbIsolationManagerTest extends TestCase
{
    private string $integrationDir;

    private string $configPath;

    protected function setUp(): void
    {
        $this->integrationDir = tempnam(sys_get_temp_dir(), 'ptp_integration_dir_');
        unlink($this->integrationDir);
        mkdir($this->integrationDir . '/etc', 0700, true);
        mkdir($this->integrationDir . '/framework', 0700, true);
        // A minimal stand-in for the real dev/tests/integration/framework/bootstrap.php.
        file_put_contents($this->integrationDir . '/framework/bootstrap.php', "<?php\n// real bootstrap stand-in\n");

        $this->configPath = $this->integrationDir . '/etc/install-config-mysql.php';
        $this->writeConfig($this->configPath, [
            'db-host' => 'localhost',
            'db-user' => 'root',
            'db-password' => 'secret',
            'db-name' => 'magento_integration_tests',
            'backend-frontname' => 'backend',
        ]);
    }

    protected function tearDown(): void
    {
        $this->removeDirectoryRecursively($this->integrationDir);
    }

    private function writeConfig(string $path, array $config): void
    {
        file_put_contents($path, '<?php return ' . var_export($config, true) . ';');
    }

    private function removeDirectoryRecursively(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . '/' . $item;
            is_dir($path) ? $this->removeDirectoryRecursively($path) : unlink($path);
        }
        rmdir($directory);
    }

    public function testIsApplicableRequiresMultipleProcessesAndAnIntegrationType(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());

        $this->assertTrue($manager->isApplicable(['integration'], 4));
        $this->assertTrue($manager->isApplicable(['integration-integrity'], 2));
        $this->assertFalse($manager->isApplicable(['integration'], 1), 'Single process needs no isolation');
        $this->assertFalse($manager->isApplicable(['unit', 'static-default'], 4), 'Non-integration types are unaffected');
    }

    public function testPrepareProvisionsOneDatabasePerWorker(): void
    {
        $provisioner = new FakeDatabaseProvisioner();
        $manager = new IntegrationDbIsolationManager($provisioner);

        $manager->prepare($this->configPath, 3);

        $this->assertCount(1, $provisioner->calls);
        $this->assertSame('localhost', $provisioner->calls[0]['host']);
        $this->assertSame('root', $provisioner->calls[0]['user']);
        $this->assertSame('secret', $provisioner->calls[0]['password']);
        $this->assertSame(
            ['magento_integration_tests_1', 'magento_integration_tests_2', 'magento_integration_tests_3'],
            $provisioner->calls[0]['databaseNames']
        );
    }

    public function testPrepareNeverModifiesTheBaseConfigFile(): void
    {
        $originalContent = file_get_contents($this->configPath);
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());

        $manager->prepare($this->configPath, 3);

        $this->assertSame(
            $originalContent,
            file_get_contents($this->configPath),
            'install-config-mysql.php must never be mutated - only additive, run-scoped files are written'
        );
    }

    public function testBootstrapOverrideResolvesTheDatabaseNameFromTheTestTokenEnvVar(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());
        $manager->prepare($this->configPath, 3);

        $bootstrapPath = $manager->getBootstrapOverridePath();
        $this->assertNotNull($bootstrapPath);
        $this->assertFileExists($bootstrapPath);

        putenv('TEST_TOKEN=2');
        try {
            require $bootstrapPath;
        } finally {
            putenv('TEST_TOKEN');
        }

        $this->assertTrue(defined('TESTS_INSTALL_CONFIG_FILE'));
        $resolvedConfigPath = dirname($bootstrapPath) . '/' . basename(TESTS_INSTALL_CONFIG_FILE);
        $this->assertFileExists($resolvedConfigPath);
        $resolvedConfig = require $resolvedConfigPath;
        $this->assertSame('magento_integration_tests_2', $resolvedConfig['db-name']);
        $this->assertSame('secret', $resolvedConfig['db-password'], 'Unrelated config keys must be preserved');
    }

    public function testEachRunUsesItsOwnDirectorySoConcurrentRunsCannotCollide(): void
    {
        $managerA = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());
        $managerB = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());

        $managerA->prepare($this->configPath, 2);
        $managerB->prepare($this->configPath, 2);

        $this->assertNotSame($managerA->getBootstrapOverridePath(), $managerB->getBootstrapOverridePath());
        $this->assertFileExists($managerA->getBootstrapOverridePath());
        $this->assertFileExists($managerB->getBootstrapOverridePath());

        $managerA->cleanup();
        // managerA's cleanup must not affect managerB's still-active run.
        $this->assertFileExists($managerB->getBootstrapOverridePath());
    }

    public function testCleanupRemovesTheRunDirectory(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());
        $manager->prepare($this->configPath, 2);
        $runDirectory = dirname($manager->getBootstrapOverridePath());

        $manager->cleanup();

        $this->assertDirectoryDoesNotExist($runDirectory);
        $this->assertNull($manager->getBootstrapOverridePath());
    }

    public function testCleanupWithoutPrepareIsANoOp(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());

        $manager->cleanup();

        $this->assertFileExists($this->configPath);
    }

    public function testPrepareIsANoOpWhenTheConfigFileDoesNotExist(): void
    {
        $provisioner = new FakeDatabaseProvisioner();
        $manager = new IntegrationDbIsolationManager($provisioner);

        $manager->prepare($this->configPath . '.missing', 2);

        $this->assertSame([], $provisioner->calls);
        $this->assertNull($manager->getBootstrapOverridePath());
    }

    public function testGetBootstrapOverridePathIsNullBeforePrepare(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());

        $this->assertNull($manager->getBootstrapOverridePath());
    }
}
