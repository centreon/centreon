<?php

namespace FixtureApp\Host\Domain;

final class Host
{
}

namespace FixtureApp\Host\Infrastructure\ApiPlatform;

final class HostResource
{
}

final class HostChoicesOutput
{
}

namespace FixtureApp\Host\Infrastructure;

/**
 * @template TFrom
 * @template TTo
 */
interface TransformerInterface
{
    /**
     * @param TFrom $from
     * @return TTo
     */
    public function transform(mixed $from): mixed;
}

/**
 * @implements TransformerInterface<array{id: int}, \FixtureApp\Host\Domain\Host>
 */
final class HostTransformer implements TransformerInterface
{
    public function transform(mixed $from): mixed
    {
        return new \FixtureApp\Host\Domain\Host();
    }
}

/**
 * @implements TransformerInterface<array{id: int}, \FixtureApp\Host\Domain\Host>
 */
final class DbalHostTransformer implements TransformerInterface
{
    public function transform(mixed $from): mixed
    {
        return new \FixtureApp\Host\Domain\Host();
    }
}

/**
 * @implements TransformerInterface<\FixtureApp\Host\Domain\Host, \FixtureApp\Host\Infrastructure\ApiPlatform\HostResource>
 */
final class ResourceHostTransformer implements TransformerInterface
{
    public function transform(mixed $from): mixed
    {
        return new \FixtureApp\Host\Infrastructure\ApiPlatform\HostResource();
    }
}

/**
 * @implements TransformerInterface<\FixtureApp\Host\Domain\Host, array{id: int}>
 */
final class HostRowTransformer implements TransformerInterface
{
    public function transform(mixed $from): mixed
    {
        return ['id' => 1];
    }
}

/**
 * @implements TransformerInterface<\FixtureApp\Host\Domain\Host, \FixtureApp\Host\Infrastructure\ApiPlatform\HostChoicesOutput>
 */
final class HostChoicesTransformer implements TransformerInterface
{
    public function transform(mixed $from): mixed
    {
        return new \FixtureApp\Host\Infrastructure\ApiPlatform\HostChoicesOutput();
    }
}
