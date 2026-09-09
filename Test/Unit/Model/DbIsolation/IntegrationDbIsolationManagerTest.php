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
use RuntimeException;

class IntegrationDbIsolationManagerTest extends TestCase
{
    private string $configPath;

    protected function setUp(): void
    {
        $this->configPath = tempnam(sys_get_temp_dir(), 'ptp_install_config_') . '.php';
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
        foreach ([$this->configPath, $this->configPath . '.parallel-tests-plus.bak'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function writeConfig(string $path, array $config): void
    {
        file_put_contents($path, '<?php return ' . var_export($config, true) . ';');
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

    public function testPrepareRewritesConfigToResolveTheDatabaseNameFromTheTestTokenEnvVar(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());
        $manager->prepare($this->configPath, 3);

        $this->assertFileExists($this->configPath . '.parallel-tests-plus.bak');

        putenv('TEST_TOKEN=2');
        try {
            $rewritten = require $this->configPath;
        } finally {
            putenv('TEST_TOKEN');
        }

        $this->assertSame('magento_integration_tests_2', $rewritten['db-name']);
        $this->assertSame('secret', $rewritten['db-password'], 'Unrelated config keys must be preserved');
    }

    public function testConfigFallsBackToBaseDbNameWhenTestTokenIsNotSet(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());
        $manager->prepare($this->configPath, 2);

        putenv('TEST_TOKEN');
        $rewritten = require $this->configPath;

        $this->assertSame('magento_integration_tests', $rewritten['db-name']);
    }

    public function testCleanupRestoresTheOriginalConfigFile(): void
    {
        $originalContent = file_get_contents($this->configPath);
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());

        $manager->prepare($this->configPath, 2);
        $manager->cleanup();

        $this->assertSame($originalContent, file_get_contents($this->configPath));
        $this->assertFileDoesNotExist($this->configPath . '.parallel-tests-plus.bak');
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
    }

    public function testPrepareRefusesToOverwriteAStaleBackup(): void
    {
        $manager = new IntegrationDbIsolationManager(new FakeDatabaseProvisioner());
        copy($this->configPath, $this->configPath . '.parallel-tests-plus.bak');

        $this->expectException(RuntimeException::class);
        $manager->prepare($this->configPath, 2);
    }
}
