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
 * Ensures a set of databases exist. Implementations must never drop or alter
 * an existing database - only create missing ones.
 */
interface DatabaseProvisionerInterface
{
    /**
     * @param string $host
     * @param string $user
     * @param string $password
     * @param string[] $databaseNames
     */
    public function ensureDatabasesExist(string $host, string $user, string $password, array $databaseNames): void;
}
