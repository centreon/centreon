<?php

namespace App\Host\Domain\Repository;

final class Host
{
}

interface HostRepository
{
    public function findById(int $id): ?Host;

    public function getById(int $id): Host;

    public function getByName(string $name): ?Host;

    public function loadAll(): array;

    public function resolveTemplate(int $id): Host;
}

final class HostCounter
{
    public function getMaybe(): ?Host
    {
        return null;
    }
}
