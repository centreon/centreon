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

namespace Tests\www\class\CentreonClapi;

use CentreonClapi\CentreonClapiException;
use CentreonClapi\CentreonUtils;
use PHPUnit\Framework\TestCase;

final class CentreonUtilsTest extends TestCase
{
    public function testNormalizeGeoCoordsGivesTheStoredForm(): void
    {
        self::assertSame('48.85,2.35', CentreonUtils::normalizeGeoCoords('48.85 , 2.35'));
    }

    public function testNormalizeGeoCoordsClearsTheCoordinatesForAnEmptyValue(): void
    {
        self::assertNull(CentreonUtils::normalizeGeoCoords(''));
    }

    public function testNormalizeGeoCoordsRejectsInvalidCoordinatesWithTheClapiError(): void
    {
        $this->expectException(CentreonClapiException::class);
        $this->expectExceptionMessage('Invalid geo coords');

        CentreonUtils::normalizeGeoCoords('Paris');
    }
}
