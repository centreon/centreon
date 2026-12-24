<?php

namespace App\Host\Domain;

use DateTime;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class Clocked
{
    public function __construct(private ClockInterface $clock)
    {
    }

    public function run(int $timestamp): void
    {
        $a = new DateTimeImmutable();
        $b = new \DateTimeImmutable('now');
        $c = new DateTime('NOW');
        $d = time();
        $e = date('Y-m-d');
        $f = date('Y-m-d', $timestamp);
        $g = new DateTimeImmutable('2026-01-01');
        $h = new DateTimeImmutable('@' . $timestamp);
        $i = $this->clock->now();
    }
}

namespace Centreon\Legacy;

final class NotTargeted
{
    public function run(): void
    {
        $a = new \DateTimeImmutable();
        $b = time();
    }
}
