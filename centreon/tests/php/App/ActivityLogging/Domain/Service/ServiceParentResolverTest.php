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

namespace Tests\App\ActivityLogging\Domain\Service;

use App\ActivityLogging\Domain\Aggregate\ResolvedTarget;
use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Service\ServiceParentResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceParentResolverTest extends TestCase
{
    /**
     * @param array<int, string> $hostNames
     * @param list<string> $expectedParentNames
     */
    #[DataProvider('provideHostPrefixes')]
    public function testItMovesTheHostPrefixToTheParent(
        string $serviceName,
        ServiceParent $parent,
        array $hostNames,
        string $expectedName,
        array $expectedParentNames,
    ): void {
        $resolved = (new ServiceParentResolver())->resolve($this->service($serviceName), $parent, $hostNames, []);

        self::assertEquals(
            new ResolvedTarget(new TargetName($expectedName), ServiceParentTypeEnum::Host, $expectedParentNames),
            $resolved,
        );
    }

    /**
     * @return iterable<string, array{string, ServiceParent, array<int, string>, string, list<string>}>
     */
    public static function provideHostPrefixes(): iterable
    {
        $oneHost = new ServiceParent(ServiceParentTypeEnum::Host, [10]);

        yield 'resolved host prefix' => ['srv1/cpu', $oneHost, [10 => 'srv1'], 'cpu', ['srv1']];

        yield 'resolved host prefix, slash in the service part' => ['srv1/disk /var', $oneHost, [10 => 'srv1'], 'disk /var', ['srv1']];

        yield 'resolved host, name prefixed by another host' => ['other/cpu', $oneHost, [10 => 'srv1'], 'other/cpu', ['srv1']];

        yield 'resolved host, name containing it before a slash' => ['myweb/x', $oneHost, [10 => 'web'], 'x', ['myweb']];

        yield 'resolved host contained after the first slash' => ['a/srv1/cpu', $oneHost, [10 => 'srv1'], 'srv1/cpu', ['a']];

        yield 'resolved host, prefix without slash' => ['srv1cpu', $oneHost, [10 => 'srv1'], 'srv1cpu', ['srv1']];

        yield 'unresolved host, split at the first slash' => ['old/disk /var', $oneHost, [], 'disk /var', ['old']];

        yield 'unresolved host, slash inside the service name' => ['Disk-/var', $oneHost, [], 'var', ['Disk-']];

        yield 'two hosts, never split' => [
            'srv1/cpu',
            new ServiceParent(ServiceParentTypeEnum::Host, [10, 11]),
            [10 => 'srv1', 11 => 'srv2'],
            'srv1/cpu',
            ['srv1', 'srv2'],
        ];
    }

    public function testItDropsUnresolvedNamesAndOmitsAnEmptyParent(): void
    {
        $resolver = new ServiceParentResolver();

        self::assertEquals(
            new ResolvedTarget(new TargetName('cpu'), ServiceParentTypeEnum::Host, ['srv2']),
            $resolver->resolve($this->service('cpu'), new ServiceParent(ServiceParentTypeEnum::Host, [10, 11]), [11 => 'srv2'], []),
        );
        self::assertEquals(
            new ResolvedTarget(new TargetName('cpu'), ServiceParentTypeEnum::HostGroup, ['group2']),
            $resolver->resolve($this->service('cpu'), new ServiceParent(ServiceParentTypeEnum::HostGroup, [20, 21]), [20 => 'srv1'], [21 => 'group2']),
        );
        self::assertEquals(
            new ResolvedTarget(new TargetName('cpu')),
            $resolver->resolve($this->service('cpu'), new ServiceParent(ServiceParentTypeEnum::Host, [10]), [], [10 => 'group1']),
        );
        self::assertEquals(
            new ResolvedTarget(new TargetName('cpu')),
            $resolver->resolve($this->service('cpu'), new ServiceParent(ServiceParentTypeEnum::HostGroup, [20]), [], []),
        );
        self::assertEquals(
            new ResolvedTarget(new TargetName('srv1/cpu')),
            $resolver->resolve($this->service('srv1/cpu'), null, [10 => 'srv1'], []),
        );
    }

    public function testASplitNameStartingWithASlashHasNoParent(): void
    {
        $resolver = new ServiceParentResolver();
        $oneHost = new ServiceParent(ServiceParentTypeEnum::Host, [10]);

        self::assertEquals(
            new ResolvedTarget(new TargetName('srv/x')),
            $resolver->resolve($this->service('/srv/x'), $oneHost, [10 => 'srv'], []),
        );
        self::assertEquals(
            new ResolvedTarget(new TargetName('cpu')),
            $resolver->resolve($this->service('/cpu'), $oneHost, [], []),
        );
    }

    public function testItOnlyResolvesServicesAndKeepsClapiNamesWhole(): void
    {
        $resolver = new ServiceParentResolver();
        $host = new Target(new TargetId(1), new TargetName('srv1/cpu'), TargetTypeEnum::Host);

        self::assertEquals(
            new ResolvedTarget(new TargetName('srv1/cpu')),
            $resolver->resolve($host, new ServiceParent(ServiceParentTypeEnum::Host, [10]), [10 => 'srv1'], []),
        );
        self::assertEquals(
            new ResolvedTarget(new TargetName('srv1 - cpu'), ServiceParentTypeEnum::Host, ['srv1']),
            $resolver->resolve($this->service('srv1 - cpu'), new ServiceParent(ServiceParentTypeEnum::Host, [10]), [10 => 'srv1'], []),
        );
    }

    private function service(string $name): Target
    {
        return new Target(new TargetId(1), new TargetName($name), TargetTypeEnum::Service);
    }
}
