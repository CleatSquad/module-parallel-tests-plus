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

use CleatSquad\ParallelTestsPlus\Model\DbIsolation\PdoDatabaseProvisioner;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PdoDatabaseProvisionerTest extends TestCase
{
    #[DataProvider('unsafeDatabaseNameProvider')]
    public function testRejectsUnsafeDatabaseNamesBeforeOpeningAnyConnection(string $unsafeName): void
    {
        $provisioner = new PdoDatabaseProvisioner();

        $this->expectException(InvalidArgumentException::class);

        // An unreachable host proves validation happens before any connection attempt:
        // a PDO connection error would throw PDOException instead.
        $provisioner->ensureDatabasesExist('unreachable-host.invalid', 'user', 'password', [$unsafeName]);
    }

    public static function unsafeDatabaseNameProvider(): array
    {
        return [
            'backtick injection' => ['db`; DROP DATABASE other; --'],
            'space' => ['db name'],
            'semicolon' => ['db;name'],
            'empty string' => [''],
        ];
    }
}
