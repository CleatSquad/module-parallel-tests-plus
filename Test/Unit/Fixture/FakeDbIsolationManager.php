<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Test\Unit\Fixture;

use CleatSquad\ParallelTestsPlus\Model\DbIsolation\DbIsolationManagerInterface;

/**
 * Test double recording prepare()/cleanup() calls without touching any real database or file.
 */
class FakeDbIsolationManager implements DbIsolationManagerInterface
{
    public bool $prepared = false;

    public bool $cleanedUp = false;

    /**
     * @var array{configPath: string, processes: int}|null
     */
    public ?array $lastPrepareArgs = null;

    public function __construct(private readonly bool $applicable = true)
    {
    }

    /**
     * @inheritdoc
     */
    public function isApplicable(array $runCommandKeys, int $processes): bool
    {
        return $this->applicable && $processes > 1;
    }

    /**
     * @inheritdoc
     */
    public function prepare(string $configPath, int $processes): void
    {
        $this->prepared = true;
        $this->lastPrepareArgs = ['configPath' => $configPath, 'processes' => $processes];
    }

    /**
     * @inheritdoc
     */
    public function getBootstrapOverridePath(): ?string
    {
        return $this->prepared ? '/fake/bootstrap.php' : null;
    }

    /**
     * @inheritdoc
     */
    public function cleanup(): void
    {
        $this->cleanedUp = true;
    }
}
