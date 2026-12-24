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

namespace Tests\App\Reporting\Infrastructure\Dbal;

use App\Reporting\Infrastructure\Dbal\DbalReportingTimeSettingsRepository;
use App\Reporting\Infrastructure\Dbal\ReportingTimeSettingsTransformer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalReportingTimeSettingsRepositoryTest extends KernelTestCase
{
    use DbalRepositoryTestTrait;

    protected function setUp(): void
    {
        $this->connect();
    }

    public function testItReadsThePlatformsReportingParameters(): void
    {
        $this->setReportingSettings(['Monday', 'Friday', 'Sunday'], 8, 30, 18, 15);
        // a user's own parameter is not the platform's
        $this->connection->insert('contact_param', ['cp_key' => 'report_Tuesday', 'cp_value' => '1', 'cp_contact_id' => 1]);

        $settings = (new DbalReportingTimeSettingsRepository($this->connection, new ReportingTimeSettingsTransformer()))->get();

        self::assertSame([1, 5, 7], $settings->weekdays());
        self::assertSame(30_600, $settings->dayStart);
        self::assertSame(65_700, $settings->dayEnd);
    }
}
