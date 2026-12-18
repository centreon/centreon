<?php

namespace FixtureApp\Host\Domain;

final class Macro
{
}

enum MacroTypeEnum: string
{
    case Custom = 'custom';
}

final class Host implements \Countable
{
    /**
     * @return list<Macro>
     */
    public function macros(): array
    {
        return [];
    }

    /**
     * @return Macro[]
     */
    public function legacyMacros(): array
    {
        return [];
    }

    /**
     * @return list<Macro>|null
     */
    public function nullableMacros(): ?array
    {
        return null;
    }

    /**
     * @return iterable<Macro>
     */
    public function iterableMacros(): iterable
    {
        return [];
    }

    /**
     * @return \Generator<int, Macro>
     */
    public function generatedMacros(): \Generator
    {
        yield new Macro();
    }

    /**
     * @return \FixtureApp\Shared\Domain\Collection<Macro>|null
     */
    public function macroCollection(): ?\FixtureApp\Shared\Domain\Collection
    {
        return null;
    }

    /**
     * @return \IteratorAggregate<int, Macro>&\Countable
     */
    public function pagedMacros(): \IteratorAggregate&\Countable
    {
        return new \FixtureApp\Shared\Domain\Collection();
    }

    /**
     * @return list<MacroTypeEnum>
     */
    public function types(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return [];
    }

    /**
     * @return list<Macro>
     */
    private function privateMacros(): array
    {
        return [];
    }

    public function count(): int
    {
        return 0;
    }
}

final class HostProvider implements \Vendor\Framework\Provider
{
    /**
     * @return list<Macro>
     */
    public function provide(): array
    {
        return [];
    }
}

namespace FixtureApp\Host\Infrastructure\ApiPlatform\Resource;

final class HostResource
{
    /**
     * @return list<\FixtureApp\Host\Domain\Macro>
     */
    public function getMacros(): array
    {
        return [];
    }
}

namespace Vendor\Framework;

interface Provider
{
    /**
     * @return list<object>
     */
    public function provide(): array;
}

namespace FixtureApp\Shared\Domain;

/**
 * @template T of object
 * @implements \IteratorAggregate<int, T>
 */
final class Collection implements \IteratorAggregate
{
    public function getIterator(): \Iterator
    {
        return new \ArrayIterator([]);
    }

    /**
     * @return list<object>
     */
    public function toArray(): array
    {
        return [];
    }
}
