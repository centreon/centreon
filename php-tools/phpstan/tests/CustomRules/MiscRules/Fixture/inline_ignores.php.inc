<?php

namespace App\Host\Infrastructure;

/**
 * @phpstan-ignore method.unused
 */
final class Ignored
{
    public function run(): int
    {
        $a = 1; // @phpstan-ignore-line
        // @phpstan-ignore-next-line
        $b = 2;
        /* @phpstan-ignore argument.type (a reason) */
        $c = '@phpstan-ignore in a string is not a comment';

        // a plain comment
        return $a + $b;
    }
}
