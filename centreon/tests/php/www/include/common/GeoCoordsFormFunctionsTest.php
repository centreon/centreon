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

namespace Tests\www\include\common;

use HTML_QuickForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../../www/include/common/common-Func.php';

final class GeoCoordsFormFunctionsTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $previousPost;

    protected function setUp(): void
    {
        $this->previousPost = $_POST;
    }

    protected function tearDown(): void
    {
        $_POST = $this->previousPost;
    }

    #[DataProvider('acceptedGeoCoordsProvider')]
    public function testTheGeoCoordsFieldSavesTheStoredForm(string $submittedCoords, string $expectedCoords): void
    {
        $form = $this->submitGeoCoords($submittedCoords);

        self::assertTrue($form->validate());
        self::assertSame($expectedCoords, $form->getSubmitValue('geo_coords'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedGeoCoordsProvider(): iterable
    {
        yield 'stored form' => ['48.85,2.35', '48.85,2.35'];

        yield 'spaces around the comma' => ['48.85 , 2.35', '48.85,2.35'];

        yield 'more than 6 decimals' => ['48.123456789,2.123456789', '48.123456,2.123456'];

        yield 'latitude limit after truncation' => ['90.0000001,0', '90.000000,0'];

        yield 'empty value' => ['', ''];

        yield 'whitespace only' => ['   ', ''];
    }

    #[DataProvider('rejectedGeoCoordsProvider')]
    public function testTheGeoCoordsFieldRejectsInvalidCoordinates(string $submittedCoords): void
    {
        $form = $this->submitGeoCoords($submittedCoords);

        self::assertFalse($form->validate());
        self::assertSame('geo coords are not valid', $form->getElementError('geo_coords'));
        self::assertSame($submittedCoords, $form->getSubmitValue('geo_coords'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedGeoCoordsProvider(): iterable
    {
        yield 'a place name' => ['Paris'];

        yield 'wrong separator' => ['80;20'];

        yield 'latitude out of range' => ['91,2'];

        yield 'longitude out of range' => ['48,181'];
    }

    public function testValidateGeoCoordsRejectsANonStringValue(): void
    {
        self::assertFalse(validateGeoCoords(['48.85,2.35']));
    }

    public function testFilterGeoCoordsKeepsANonStringValue(): void
    {
        self::assertSame(['48.85,2.35'], filterGeoCoords(['48.85,2.35']));
    }

    /**
     * Builds the geo_coords field as the host, service, meta-service and service group forms do.
     */
    private function submitGeoCoords(string $coords): HTML_QuickForm
    {
        $_POST = ['geo_coords' => $coords];

        $form = new HTML_QuickForm('Form', 'post');
        $form->registerRule('validate_geo_coords', 'callback', 'validateGeoCoords');
        $form->addElement('text', 'geo_coords', 'Geographic coordinates');
        $form->addRule('geo_coords', 'geo coords are not valid', 'validate_geo_coords');
        $form->applyFilter('geo_coords', 'filterGeoCoords');

        return $form;
    }
}
