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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphCurveApiTestTrait;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class DuplicateGraphCurvesProcessorTest extends ApiTestCase
{
    use GraphCurveApiTestTrait;
    private const URI = '/api/configuration/graph_curves/_duplicate';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphCurveFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('POST', self::URI, ['json' => ['ids' => [1]]]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItAnswersOneMemberPerCopyAndPerCurveNotCopied(): void
    {
        $id = $this->insertCurve("{$this->tag} rta", ['ds_tickness' => 3]);
        $this->insertCurve("{$this->tag} rta_1", ['ds_name' => "{$this->tag}_other"]);
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);

        $body = $this->request('POST', self::URI, ['json' => ['ids' => [$id, 999_999_999], 'nb_duplicates' => 2]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        $copyIds = [];
        foreach ([$member[0], $member[1]] as $copy) {
            self::assertSame(204, $copy['status']);
            self::assertSame('Graph curve duplicated successfully', $copy['message']);
            Assert::string($copy['graph_curve']);
            self::assertMatchesRegularExpression('#^/api/configuration/graph_curves/\d+$#', $copy['graph_curve']);
            $copyIds[] = (int) basename($copy['graph_curve']);
        }
        self::assertSame(
            ['status' => 404, 'message' => 'Graph curve with ID 999999999 not found', 'source_id' => 999_999_999],
            $this->withoutJsonLdKeys($member[2]),
        );

        $copies = array_map($this->storedCurve(...), $copyIds);
        self::assertSame(["{$this->tag} rta_2", "{$this->tag} rta_3"], array_column($copies, 'name'));
        self::assertSame([3, 3], array_column($copies, 'ds_tickness'), 'a copy keeps the settings the API does not expose');
        self::assertSame(['0', '0'], array_column($copies, 'default_tpl1'));
    }

    public function testACopyOfTheDefaultCurveIsNotTheDefault(): void
    {
        $defaultId = $this->defaultCurveId();
        $this->login();

        $body = $this->request('POST', self::URI, ['json' => ['ids' => [$defaultId]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        $member = $body['member'];
        Assert::isList($member);
        Assert::isArray($member[0]);
        Assert::string($member[0]['graph_curve']);
        self::assertSame('0', $this->storedCurve((int) basename($member[0]['graph_curve']))['default_tpl1']);
        self::assertSame($defaultId, $this->defaultCurveId());
    }

    public function testACurveWhoseCopiesWouldHaveATooLongNameIsNotCopied(): void
    {
        $id = $this->insertCurve(str_pad("{$this->tag} ", 255, 'x'), ['ds_name' => "{$this->tag}_long"]);
        $this->login();

        $body = $this->request('POST', self::URI, ['json' => ['ids' => [$id]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [['status' => 422, 'message' => "The copies of the graph curve with ID {$id} would have a name longer than 255 characters", 'source_id' => $id]],
            $this->withoutJsonLdKeys($body['member']),
        );
    }

    public function testInvalidValuesAreReportedPerField(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['ids' => [], 'nb_duplicates' => 0]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            ['ids' => 'IDs array cannot be empty', 'nb_duplicates' => 'This value should be between 1 and 100.'],
            $this->violations($response->toArray(false)),
        );
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $response = $this->request('POST', self::URI, ['json' => ['ids' => [$id]]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to duplicate graph curves', $response->toArray(false)['message']);
    }
}
