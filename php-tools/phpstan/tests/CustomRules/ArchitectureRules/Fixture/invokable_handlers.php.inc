<?php

namespace FixtureApp\Invokable;

#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsHandler
{
}

#[AsHandler]
final class InvokeOnlyHandler
{
    public function __invoke(): void
    {
    }
}

#[AsHandler]
final class ConstructedHandler
{
    public function __construct()
    {
    }

    public function __invoke(): void
    {
    }
}

#[AsHandler]
final class HandlerWithoutInvoke
{
    public function __construct()
    {
    }
}

#[AsHandler]
final class HandlerWithExtraMethod
{
    public function __invoke(): void
    {
    }

    public function reset(): void
    {
    }
}

trait Invokes
{
    public function __invoke(): void
    {
    }
}

#[AsHandler]
final class TraitInvokedHandler
{
    use Invokes;

    public function __construct()
    {
    }
}

trait InvokesAndResets
{
    public function __invoke(): void
    {
    }

    public function reset(): void
    {
    }
}

#[AsHandler]
final class TraitResetHandler
{
    use InvokesAndResets;
}

final class UnmarkedService
{
    public function run(): void
    {
    }
}
