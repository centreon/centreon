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

namespace App\PlatformStatus\Domain\Model\PollerPerformance;

enum MapNodeKindEnum: string
{
    case Engine = 'engine';
    case Broker = 'broker';
    case Database = 'database';
    case Graphs = 'graphs';
    case StreamConnector = 'stream_connector';
    case Script = 'script';
    case File = 'file';

    /** A server that is not a poller the user may see. */
    case Server = 'server';

    case Other = 'other';

    public static function ofEndpointType(string $type): self
    {
        return match ($type) {
            'unified_sql', 'sql', 'storage' => self::Database,
            'rrd' => self::Graphs,
            'lua' => self::StreamConnector,
            'event_script' => self::Script,
            'file' => self::File,
            default => self::Other,
        };
    }
}
