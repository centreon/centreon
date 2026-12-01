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

namespace Centreon\Infrastructure\RemoteChannel;

use Core\RemoteChannel\Domain\Model\RemoteChannel;

/**
 * Listen address of the engine and broker gRPC management APIs (engine rpc_listen_address, broker grpc
 * listen_address), which have no authentication.
 *
 * Only a containerized poller on the Gorgone channel opens them to its network: Gorgone reaches them from
 * another container. MON-215450 D-26: on the broker channel nothing calls them remotely, so they stay on the
 * loopback whatever the poller_type (the central on the broker channel is poller_type docker).
 */
final class RpcListenAddress
{
    private const LOOPBACK = '127.0.0.1';
    private const ANY = '0.0.0.0';

    /**
     * @param string|null $pollerType nagios_server.poller_type ('vm'|'docker')
     * @param string|null $remoteChannel nagios_server.remote_channel ('gorgone'|'broker')
     */
    public static function of(?string $pollerType, ?string $remoteChannel): string
    {
        if ($remoteChannel === RemoteChannel::Broker->value) {
            return self::LOOPBACK;
        }

        return $pollerType === 'docker' ? self::ANY : self::LOOPBACK;
    }
}
