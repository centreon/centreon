<?php

namespace FixtureApp\Labels\Shared\Infrastructure;

interface TransformerInterface
{
    public function transform(mixed $from): mixed;
}

namespace FixtureApp\Labels\Host\Infrastructure;

use FixtureApp\Labels\Shared\Infrastructure\TransformerInterface;

final class HostTransformer implements TransformerInterface
{
    public function transform(mixed $from): mixed
    {
        return $from;
    }
}

final class HostLabelTransformer
{
    public function transform(mixed $from): mixed
    {
        return $from;
    }
}

abstract class AbstractTransformer
{
}

final class HostMapper
{
}

namespace FixtureOther;

final class OtherTransformer
{
}
