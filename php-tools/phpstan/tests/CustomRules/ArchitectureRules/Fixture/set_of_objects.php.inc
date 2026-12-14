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

final class Collection
{
    /**
     * @return list<object>
     */
    public function toArray(): array
    {
        return [];
    }
}
