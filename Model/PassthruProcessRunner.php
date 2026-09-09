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
 * Default {@see ProcessRunnerInterface} implementation, backed by passthru().
 */
class PassthruProcessRunner implements ProcessRunnerInterface
{
    /**
     * @inheritdoc
     */
    public function run(string $command, string $workingDirectory): int
    {
        $originalDir = getcwd();
        chdir($workingDirectory);
        try {
            // $command is passed through unescaped, same as Magento's native
            // dev:tests:run: it is meant to carry multiple shell tokens (e.g. "--filter=Foo bar.php"),
            // so escaping the whole string would break that. This command is a local dev CLI tool
            // invoked directly by the developer, not fed untrusted input from a remote caller.
            // passthru() call have to be here.
            // phpcs:ignore Magento2.Security.InsecureFunction
            passthru($command, $returnVal);
            return (int)$returnVal;
        } finally {
            if ($originalDir !== false) {
                chdir($originalDir);
            }
        }
    }
}
