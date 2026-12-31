<?php

namespace Core\Host\Application\Repository;

interface ReadHostRepositoryInterface
{
}

interface HostRepositoryInterface
{
}

namespace Core\Host\Infrastructure\Repository;

use Core\Host\Application\Repository\HostRepositoryInterface;
use Core\Host\Application\Repository\ReadHostRepositoryInterface;

final class DbReadHostRepository implements ReadHostRepositoryInterface
{
}

final class DbHostRepository implements HostRepositoryInterface
{
}

final class DbReadFullyQualifiedHostRepository implements \Core\Host\Application\Repository\ReadHostRepositoryInterface
{
}

final class DbReadHostRepositoryWithoutInterface
{
}
