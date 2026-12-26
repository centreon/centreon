<?php

namespace FixtureApp\Io\Shared\Infrastructure;

interface TransformerInterface
{
    public function transform(mixed $from): mixed;
}

namespace FixtureApp\Io\Shared\Domain;

interface VaultInterface
{
}

final class InMemoryVault implements VaultInterface
{
}

namespace FixtureApp\Io\Host\Domain\Repository;

interface HostRepository
{
}

namespace FixtureApp\Io\Host\Infrastructure;

use FixtureApp\Io\Host\Domain\Repository\HostRepository;
use FixtureApp\Io\Shared\Domain\InMemoryVault;
use FixtureApp\Io\Shared\Domain\VaultInterface;
use FixtureApp\Io\Shared\Infrastructure\TransformerInterface;

final class UrlGenerator
{
}

final class PureTransformer implements TransformerInterface
{
    public function __construct(private PureTransformer|null $inner, private UrlGenerator $urls, private string $path)
    {
    }

    public function transform(mixed $from): mixed
    {
        return $from;
    }
}

final class FetchingTransformer implements TransformerInterface
{
    public function __construct(private HostRepository $hosts, private InMemoryVault $vault)
    {
    }

    public function transform(mixed $from): mixed
    {
        return $from;
    }
}

final class DbalHostRepository implements HostRepository
{
}

final class ConcreteRepositoryTransformer implements TransformerInterface
{
    public function __construct(private DbalHostRepository $hosts)
    {
    }

    public function transform(mixed $from): mixed
    {
        return $from;
    }
}

final class NotATransformer
{
    public function __construct(private VaultInterface $vault)
    {
    }
}
