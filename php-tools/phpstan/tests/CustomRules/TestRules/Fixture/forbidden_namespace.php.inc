<?php

namespace Tests\Core\Fixture;

use Centreon\Test\Mock\CentreonDB;

final class ServiceTest
{
    public function testDb(): void
    {
        new CentreonDB();
        new \Centreon\Test\MockingHelper();
        new \Centreon\Domain\Contact\Contact();
    }
}
