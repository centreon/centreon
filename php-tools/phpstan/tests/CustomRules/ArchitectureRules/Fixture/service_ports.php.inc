<?php

namespace FixtureApp\Ports\Domain\Model;

final class Address
{
}

namespace FixtureApp\Ports\Domain\Service;

use FixtureApp\Ports\Domain\Model\Address;

interface Resolver
{
    public function resolve(Address $address): ?string;
}

interface SpecializedResolver extends Resolver
{
}

interface AddressSource
{
    /**
     * @return list<Address>
     */
    public function all(): array;
}

interface Synchronizer
{
    public function synchronize(): void;
}

final class AddressRule
{
    public function check(): bool
    {
        return true;
    }
}

namespace FixtureApp\Ports\Application\Service;

interface Locker
{
    public function lock(string $name): bool;
}

final class Deployer
{
}
