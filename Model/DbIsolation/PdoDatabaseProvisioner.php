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

use InvalidArgumentException;
use PDO;

/**
 * Default {@see DatabaseProvisionerInterface}: creates missing databases over PDO/MySQL.
 * Never issues DROP or ALTER statements - only "CREATE DATABASE IF NOT EXISTS".
 */
class PdoDatabaseProvisioner implements DatabaseProvisionerInterface
{
    /**
     * @inheritdoc
     */
    public function ensureDatabasesExist(string $host, string $user, string $password, array $databaseNames): void
    {
        foreach ($databaseNames as $databaseName) {
            $this->assertSafeIdentifier($databaseName);
        }

        $pdo = new PDO(
            sprintf('mysql:host=%s;charset=utf8mb4', $host),
            $user,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        foreach ($databaseNames as $databaseName) {
            // Identifiers cannot be bound as PDO parameters; safety is guaranteed by the
            // allow-list validation above instead.
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $databaseName . '`');
        }
    }

    /**
     * Restrict database names to a safe allow-list before interpolating them into SQL,
     * since identifiers cannot be bound as prepared statement parameters.
     */
    private function assertSafeIdentifier(string $databaseName): void
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
            throw new InvalidArgumentException('Refusing to provision unsafe database name: ' . $databaseName);
        }
    }
}
