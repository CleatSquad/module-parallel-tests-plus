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

/**
 * Detects a known incompatibility between the installed brianium/paratest and phpunit/phpunit
 * versions, so it can be surfaced as a warning before a run.
 */
interface ParatestCompatibilityCheckerInterface
{
    /**
     * @return string|null A warning message, or null if versions are compatible or unknown.
     */
    public function check(): ?string;
}
