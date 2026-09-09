<?php

/**
 * Copyright (c) 2025 Mohamed EL Mrabet
 * CleatSquad - https://cleatsquad.dev
 *
 * This file is part of the CleatSquad_ParallelTestsPlus module.
 * Licensed under the MIT License. See the LICENSE file in the module root.
 */
declare(strict_types=1);

namespace CleatSquad\ParallelTestsPlus\Model;

use Composer\InstalledVersions;
use Throwable;

/**
 * Warns when the installed brianium/paratest and phpunit/phpunit major versions are known to be
 * incompatible with each other, instead of letting the run fail with a confusing PHPUnit/ParaTest
 * bootstrap error.
 *
 * brianium/paratest ^6.0 requires phpunit/phpunit ^9.0; ^7.0 requires ^10.0 || ^11.0 || ^12.0.
 * Widening this module's own composer.json constraint to "^6.0 || ^7.4" lets Composer's solver
 * pick whichever satisfies the host project's actual phpunit/phpunit constraint - this check only
 * catches the case where that resolution didn't happen (e.g. a manually pinned version, or a
 * project that vendors both without Composer resolving them together).
 */
class ParatestCompatibilityChecker implements ParatestCompatibilityCheckerInterface
{
    private const COMPATIBLE_PHPUNIT_MAJORS = [
        6 => [9],
        7 => [10, 11, 12],
    ];

    /**
     * @return string|null A warning message, or null if versions are compatible or unknown.
     */
    public function check(): ?string
    {
        try {
            if (!InstalledVersions::isInstalled('brianium/paratest')
                || !InstalledVersions::isInstalled('phpunit/phpunit')
            ) {
                return null;
            }

            $paratestVersion = InstalledVersions::getVersion('brianium/paratest');
            $phpunitVersion = InstalledVersions::getVersion('phpunit/phpunit');
        } catch (Throwable) {
            // Best-effort only: never block a test run because version detection failed.
            return null;
        }

        return $this->checkVersions($paratestVersion, $phpunitVersion);
    }

    /**
     * Pure version comparison, kept separate from {@see check()}'s Composer I/O so it can be
     * unit tested without depending on what is actually installed.
     */
    public function checkVersions(?string $paratestVersion, ?string $phpunitVersion): ?string
    {
        $paratestMajor = $this->majorVersion($paratestVersion);
        $phpunitMajor = $this->majorVersion($phpunitVersion);
        if ($paratestMajor === null || $phpunitMajor === null) {
            return null;
        }

        $compatibleMajors = self::COMPATIBLE_PHPUNIT_MAJORS[$paratestMajor] ?? null;
        if ($compatibleMajors === null || in_array($phpunitMajor, $compatibleMajors, true)) {
            return null;
        }

        return sprintf(
            'brianium/paratest %d.x is not known to be compatible with phpunit/phpunit %d.x '
            . '(expected phpunit %s). The run below may fail with a confusing bootstrap error - '
            . 'align both versions in composer.json if it does.',
            $paratestMajor,
            $phpunitMajor,
            implode('|', $compatibleMajors)
        );
    }

    private function majorVersion(?string $version): ?int
    {
        if ($version === null || !preg_match('/^v?(\d+)\./', $version, $matches)) {
            return null;
        }
        return (int)$matches[1];
    }
}
