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

use CleatSquad\ParallelTestsPlus\Model\ShellArgumentTokenizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ShellArgumentTokenizerTest extends TestCase
{
    #[DataProvider('casesProvider')]
    public function testTokenize(string $input, array $expected): void
    {
        $tokenizer = new ShellArgumentTokenizer();

        $this->assertSame($expected, $tokenizer->tokenize($input));
    }

    public static function casesProvider(): array
    {
        return [
            'empty string' => ['', []],
            'single flag' => ['--list-suites', ['--list-suites']],
            'two flags' => ['--filter=Foo bar.php', ['--filter=Foo', 'bar.php']],
            'quoted value with spaces stays one token' => [
                '--filter="Test::testMethod with data (1)"',
                ['--filter=Test::testMethod with data (1)'],
            ],
            'single-quoted value' => ["--filter='a b c'", ['--filter=a b c']],
            'multiple spaces collapse' => ['--a   --b', ['--a', '--b']],
            'leading/trailing whitespace is trimmed' => ['  --a  ', ['--a']],
        ];
    }

    public function testUnclosedQuoteThrows(): void
    {
        $tokenizer = new ShellArgumentTokenizer();

        $this->expectException(RuntimeException::class);

        $tokenizer->tokenize('--filter="unterminated');
    }

    public function testShellMetacharactersAreKeptAsLiteralTextInsideATokenNeverAsSeparators(): void
    {
        $tokenizer = new ShellArgumentTokenizer();

        $tokens = $tokenizer->tokenize('--filter="a; rm -rf / && echo pwned | cat"');

        $this->assertSame(['--filter=a; rm -rf / && echo pwned | cat'], $tokens);
    }
}
