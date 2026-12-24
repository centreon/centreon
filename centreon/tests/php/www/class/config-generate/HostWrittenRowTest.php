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

namespace Tests\www\class\ConfigGenerate;

use Host;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/../../../../../www/class/config-generate/host.class.php';

class HostWrittenRowTest extends TestCase
{
    private Host $host;

    protected function setUp(): void
    {
        // The constructor boots the kernel and the backend, which the cache bookkeeping does not need.
        $this->host = (new ReflectionClass(Host::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Host::class, 'hosts'))->setValue($this->host, [
            12 => [
                'host_id' => 12,
                'host_name' => 'srv-web',
                'host_address' => '10.0.0.12',
                'contacts' => 'admin,ops',
                'contact_groups' => 'Supervisors',
                'severity_id_for_services' => 3,
            ],
        ]);
    }

    public function testWrittenHostKeepsWhatServicesGeneratedLaterInheritFromIt(): void
    {
        // Anomaly Detection services are generated after every host and inherit these values.
        $this->releaseWrittenHost(12);

        $this->assertSame('srv-web', $this->host->getString(12, 'host_name'));
        $this->assertSame('admin,ops', $this->host->getString(12, 'contacts'));
        $this->assertSame('Supervisors', $this->host->getString(12, 'contact_groups'));
        $this->assertSame(3, $this->host->getSeverityForService(12));
    }

    public function testWrittenHostReleasesTheRestOfItsRow(): void
    {
        $this->releaseWrittenHost(12);

        $this->assertNull($this->host->getString(12, 'host_address'));
    }

    private function releaseWrittenHost(int $hostId): void
    {
        (new ReflectionMethod(Host::class, 'releaseWrittenHost'))->invoke($this->host, $hostId);
    }
}
