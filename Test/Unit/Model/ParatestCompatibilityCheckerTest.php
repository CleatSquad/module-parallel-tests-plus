<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Test\Unit\Model;

use CleatSquad\ParallelTestsPlus\Model\ParatestCompatibilityChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ParatestCompatibilityCheckerTest extends TestCase
{
    public function testCheckNeverThrowsAndReturnsAStringOrNull(): void
    {
        $checker = new ParatestCompatibilityChecker();

        $result = $checker->check();

        $this->assertTrue($result === null || is_string($result));
    }

    public function testCheckAgainstTheActuallyInstalledVersionsFindsNoIncompatibility(): void
    {
        // This module's own composer.json requires "brianium/paratest": "^6.0 || ^7.4" and
        // "phpunit/phpunit": "^10.5 || ^11.0" in require-dev, which are mutually compatible -
        // whatever paratest/phpunit pair the test run actually installed must not be flagged.
        $checker = new ParatestCompatibilityChecker();

        $this->assertNull($checker->check());
    }

    #[DataProvider('compatiblePairsProvider')]
    public function testCheckVersionsAcceptsKnownCompatiblePairs(string $paratest, string $phpunit): void
    {
        $checker = new ParatestCompatibilityChecker();

        $this->assertNull($checker->checkVersions($paratest, $phpunit));
    }

    public static function compatiblePairsProvider(): array
    {
        return [
            'paratest 6 + phpunit 9' => ['6.6.0', '9.6.0'],
            'paratest 7 + phpunit 10' => ['7.4.0', '10.5.0'],
            'paratest 7 + phpunit 11' => ['7.10.0', '11.0.0'],
            'paratest 7 + phpunit 12' => ['7.20.0', '12.5.34'],
            'v-prefixed version' => ['v7.20.0', 'v12.5.34'],
        ];
    }

    #[DataProvider('incompatiblePairsProvider')]
    public function testCheckVersionsFlagsKnownIncompatiblePairs(string $paratest, string $phpunit): void
    {
        $checker = new ParatestCompatibilityChecker();

        $warning = $checker->checkVersions($paratest, $phpunit);

        $this->assertNotNull($warning);
        $this->assertStringContainsString('paratest', $warning);
        $this->assertStringContainsString('phpunit', $warning);
    }

    public static function incompatiblePairsProvider(): array
    {
        return [
            'paratest 7 + phpunit 9 (the reported audit scenario)' => ['7.4.0', '9.6.0'],
            'paratest 6 + phpunit 11' => ['6.6.0', '11.0.0'],
        ];
    }

    public function testCheckVersionsReturnsNullForAnUnknownParatestMajor(): void
    {
        $checker = new ParatestCompatibilityChecker();

        $this->assertNull($checker->checkVersions('99.0.0', '9.6.0'));
    }

    public function testCheckVersionsReturnsNullWhenAVersionCannotBeParsed(): void
    {
        $checker = new ParatestCompatibilityChecker();

        $this->assertNull($checker->checkVersions('dev-main', '9.6.0'));
        $this->assertNull($checker->checkVersions('7.4.0', null));
    }
}
