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

namespace Tests\Centreon\Infrastructure\RemoteChannel;

use Centreon\Infrastructure\RemoteChannel\RpcListenAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Centreon\Infrastructure\RemoteChannel\RpcListenAddress
 */
class RpcListenAddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null, string}>
     */
    public static function pollers(): iterable
    {
        yield 'broker channel central (docker)' => ['docker', 'broker', '127.0.0.1'];

        yield 'broker channel vm poller' => ['vm', 'broker', '127.0.0.1'];

        yield 'containerized gorgone poller' => ['docker', 'gorgone', '0.0.0.0'];

        yield 'gorgone vm poller' => ['vm', 'gorgone', '127.0.0.1'];

        yield 'no remote channel stored (gorgone)' => ['docker', null, '0.0.0.0'];

        yield 'nothing stored' => [null, null, '127.0.0.1'];
    }

    #[DataProvider('pollers')]
    public function testTheGrpcApisAreOpenOnlyForContainerizedGorgonePollers(
        ?string $pollerType,
        ?string $remoteChannel,
        string $expected,
    ): void {
        $this->assertSame($expected, RpcListenAddress::of($pollerType, $remoteChannel));
    }
}
