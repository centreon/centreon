<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace App\ActivityLogging\Domain\Service;

use App\ActivityLogging\Domain\Aggregate\ResolvedTarget;
use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;

/**
 * Names the parents of a logged service.
 *
 * - Only a service has parents; every other target is returned as logged.
 * - With exactly one parent host, the logged name is split at its first slash, like the legacy page:
 *   the part before becomes the parent's name and the target keeps the part after. It is split when
 *   the name contains "<host name>/" anywhere, or when the host's name is not known any more and the
 *   name contains a slash. A name starting with a slash leaves nothing for the parent: it has none.
 * - A parent whose name is not known is dropped; a service left without any named parent has none.
 */
final readonly class ServiceParentResolver
{
    private const SEPARATOR = '/';

    /**
     * @param array<int, string> $hostNames names by host id
     * @param array<int, string> $hostGroupNames names by host group id
     */
    public function resolve(Target $target, ?ServiceParent $parent, array $hostNames, array $hostGroupNames): ResolvedTarget
    {
        if ($target->type !== TargetTypeEnum::Service || ! $parent instanceof ServiceParent) {
            return new ResolvedTarget($target->name);
        }

        if ($parent->type === ServiceParentTypeEnum::Host && count($parent->ids) === 1) {
            $split = $this->splitAtFirstSlash($target->name->value, $hostNames[$parent->ids[0]] ?? null);
            if ($split !== null) {
                [$hostName, $serviceName] = $split;

                return $hostName === ''
                    ? new ResolvedTarget(new TargetName($serviceName))
                    : new ResolvedTarget(new TargetName($serviceName), ServiceParentTypeEnum::Host, [$hostName]);
            }
        }

        $names = $parent->type === ServiceParentTypeEnum::Host ? $hostNames : $hostGroupNames;
        $parentNames = [];
        foreach ($parent->ids as $id) {
            if (($names[$id] ?? '') !== '') {
                $parentNames[] = $names[$id];
            }
        }

        if ($parentNames === []) {
            return new ResolvedTarget($target->name);
        }

        return new ResolvedTarget($target->name, $parent->type, $parentNames);
    }

    /**
     * @return array{string, string}|null the parts before and after the first slash, or null when not split
     */
    private function splitAtFirstSlash(string $serviceName, ?string $hostName): ?array
    {
        $hostIsKnown = $hostName !== null && $hostName !== '';
        if ($hostIsKnown && ! str_contains($serviceName, $hostName . self::SEPARATOR)) {
            return null;
        }

        $parts = explode(self::SEPARATOR, $serviceName, 2);
        if (count($parts) !== 2) {
            return null;
        }

        return [$parts[0], $parts[1]];
    }
}
