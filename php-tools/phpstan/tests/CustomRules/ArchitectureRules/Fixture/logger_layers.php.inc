<?php

namespace App\Host\Application\Command;

use Psr\Log\LoggerInterface;

final class CreateHostCommandHandler
{
    public function __construct(private LoggerInterface $logger)
    {
    }
}

final class DeleteHostCommandHandler
{
}

namespace App\Host\Infrastructure\Dbal;

final class DbalHostRepository
{
    public function __construct(private \Psr\Log\LoggerInterface $logger)
    {
    }
}

namespace App\Host\Infrastructure\ApiPlatform;

final class CreateHostProcessor
{
    public function __construct(private \Psr\Log\LoggerInterface $logger)
    {
    }
}
