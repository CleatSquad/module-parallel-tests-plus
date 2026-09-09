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
 * Provisions one isolated database per ParaTest worker for the integration suite, without ever
 * mutating Magento's shared install-config-mysql.php.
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
     * Provision one database per worker and generate the run-scoped, additive artifacts (config
     * files, bootstrap wrapper) {@see getBootstrapOverridePath()} points to. Never modifies
     * $baseConfigPath itself.
     */
    public function prepare(string $baseConfigPath, int $processes): void;

    /**
     * Path to pass as ParaTest/PHPUnit's --bootstrap option so each worker resolves its own
     * database from ParaTest's TEST_TOKEN env var, or null if prepare() wasn't applicable (e.g.
     * $baseConfigPath didn't exist).
     */
    public function getBootstrapOverridePath(): ?string;

    /**
     * Remove the run-scoped artifacts created by {@see prepare()}. No-op if prepare() was never
     * called, not applicable, or already cleaned up. Safe to skip entirely (e.g. the process was
     * killed): leftover artifacts are inert and never read by Magento outside of a run that is
     * explicitly pointed at them via --bootstrap.
     */
    public function cleanup(): void;
}
