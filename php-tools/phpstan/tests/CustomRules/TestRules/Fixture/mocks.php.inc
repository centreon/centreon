<?php

namespace Tests\Fixture;

use Mockery as m;
use PHPUnit\Framework\TestCase;

interface Repository
{
}

final class HandlerTest extends TestCase
{
    public function testMocks(): void
    {
        $this->createMock(Repository::class);
        self::createStub(Repository::class);
        $this->getMockBuilder(Repository::class);
        \Mockery::mock(Repository::class);
        m::spy(Repository::class);
        $this->assertTrue(true);
    }
}

final class NotATest
{
    public function createMock(string $class): void
    {
    }

    public function build(): void
    {
        $this->createMock(Repository::class);
    }
}
