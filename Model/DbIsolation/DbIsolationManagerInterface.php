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

/**
 * Provisions one isolated database per ParaTest worker for the integration suite,
 * and restores the original Magento test configuration afterwards.
 */
interface DbIsolationManagerInterface
{
    /**
     * Whether isolation is relevant for this run (integration suite selected, more than one process).
     *
     * @param string[] $runCommandKeys
     */
    public function isApplicable(array $runCommandKeys, int $processes): bool;

    /**
     * Provision one database per worker and point install-config-mysql.php at the
     * worker-specific database, keyed by ParaTest's TEST_TOKEN env var.
     */
    public function prepare(string $configPath, int $processes): void;

    /**
     * Restore install-config-mysql.php to its state before {@see prepare()}. No-op if
     * prepare() was never called or already cleaned up.
     */
    public function cleanup(): void;
}
