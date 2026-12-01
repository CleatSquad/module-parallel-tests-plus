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

use RuntimeException;

/**
 * Splits a string of shell-style arguments (as accepted by Magento's native --arguments option,
 * e.g. '--filter="Test::testMethod with data (1)"') into an argv array, honoring single and
 * double quotes, without ever invoking a shell.
 *
 * This exists so the resulting tokens can be handed to Symfony\Component\Process\Process as an
 * argv array instead of being concatenated into one string for passthru()/"sh -c" - the latter
 * lets shell metacharacters (pipes, semicolons, backticks, ...) in user-supplied arguments be
 * interpreted by the shell instead of treated as literal argument text.
 */
class ShellArgumentTokenizer
{
    /**
     * @return string[]
     */
    public function tokenize(string $arguments): array
    {
        $tokens = [];
        $current = '';
        $hasCurrent = false;
        $quote = null;
        $length = strlen($arguments);

        for ($i = 0; $i < $length; $i++) {
            $char = $arguments[$i];

            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                } else {
                    $current .= $char;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
                $hasCurrent = true;
                continue;
            }

            if (ctype_space($char)) {
                if ($hasCurrent) {
                    $tokens[] = $current;
                    $current = '';
                    $hasCurrent = false;
                }
                continue;
            }

            $current .= $char;
            $hasCurrent = true;
        }

        if ($quote !== null) {
            throw new RuntimeException('Unclosed ' . $quote . ' quote in arguments: ' . $arguments);
        }

        if ($hasCurrent) {
            $tokens[] = $current;
        }

        return $tokens;
    }
}
