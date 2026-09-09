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

use CleatSquad\ParallelTestsPlus\Model\DbIsolation\DatabaseProvisionerInterface;

/**
 * Test double recording ensureDatabasesExist() calls without opening any real connection.
 */
class FakeDatabaseProvisioner implements DatabaseProvisionerInterface
{
    /**
     * @var array<int, array{host: string, user: string, password: string, databaseNames: string[]}>
     */
    public array $calls = [];

    /**
     * @inheritdoc
     */
    public function ensureDatabasesExist(string $host, string $user, string $password, array $databaseNames): void
    {
        $this->calls[] = compact('host', 'user', 'password', 'databaseNames');
    }
}
