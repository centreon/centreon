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

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphCurveApiTestTrait;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of a partial update: route, access gates, the keys left out or cleared, and the statuses of the
 * handler's rules.
 */
final class PatchGraphCurveProcessorTest extends ApiTestCase
{
    use GraphCurveApiTestTrait;
    private const URI = '/api/configuration/graph_curves/';
    private const PATCH_HEADERS = ['Content-Type' => 'application/merge-patch+json'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphCurveFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('PATCH', self::URI . '1', ['headers' => self::PATCH_HEADERS, 'json' => ['transparency' => 10]]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItChangesWhatIsSentAndAnswersTheUpdatedCurve(): void
    {
        $id = $this->insertCurve("{$this->tag} rta", [
            'ds_legend' => 'Round trip',
            'ds_color_line_mode' => '0',
            'ds_color_line' => '#FF0000',
            'comment' => 'note',
            'ds_tickness' => 3,
        ]);
        $this->login();

        $response = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => [
            'legend' => null,
            'transparency' => 10,
            'is_stacked' => true,
            'legend_values' => ['minimum' => true, 'maximum' => true, 'average' => false],
        ]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            'id' => $id,
            'name' => "{$this->tag} rta",
            'metric_name' => "{$this->tag} rta",
            'color_mode' => 'manual',
            'line_color' => '#FF0000',
            'is_filled' => false,
            'transparency' => 10,
            'is_inverted' => false,
            'is_stacked' => true,
            'legend_values' => ['minimum' => true, 'maximum' => true, 'average' => false],
            'round_min_max' => false,
            'is_default' => false,
            'comment' => 'note',
        ], $this->withoutJsonLdKeys($response->toArray()));
        $stored = $this->storedCurve($id);
        self::assertNull($stored['ds_legend']);
        self::assertSame(3, $stored['ds_tickness'], 'a setting the API does not expose is left as it is');
    }

    public function testItMovesTheCurveToAService(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService($hostId, 'ping');
        $this->login();

        $body = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => [
            'service' => ['host_id' => $hostId, 'service_id' => $serviceId],
        ]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            ['host_id' => $hostId, 'service_id' => $serviceId, 'host_name' => "web-{$this->tag}", 'service_name' => 'ping'],
            $this->withoutJsonLdKeys($body['service']),
        );
    }

    public function testAServiceTheUserCannotSeeIsReportedOnTheServiceField(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService($hostId, 'ping');
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);

        $response = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => [
            'service' => ['host_id' => $hostId, 'service_id' => $serviceId],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['service' => 'The service does not exist on this host, or you are not allowed to access it.'], $this->violations($response->toArray(false)));
    }

    public function testMakingACurveTheDefaultWithdrawsThePreviousOne(): void
    {
        $previousDefaultId = $this->defaultCurveId();
        $id = $this->insertCurve("{$this->tag} rta", ['ds_legend' => 'Round trip']);
        $this->login();

        $body = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['is_default' => true]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($body['is_default']);
        self::assertArrayNotHasKey('legend', $body);
        self::assertSame('0', $this->storedCurve($previousDefaultId)['default_tpl1']);
        self::assertSame($id, $this->defaultCurveId());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'a required value cleared' => [['name' => null, 'transparency' => null], ['name' => 'This value cannot be null.', 'transparency' => 'This value cannot be null.']];

        yield 'an invalid value' => [['line_color' => '#12345'], ['line_color' => 'This value must be a colour written "#RRGGBB".']];

        yield 'a manual mode without colour' => [['color_mode' => 'manual'], ['line_color' => 'A line colour is required when the colour mode is manual.']];

        yield 'a transparency the graphs read as none' => [['transparency' => 0], ['transparency' => 'This value should be between 1 and 100.']];

        yield 'a metric name the graphs cannot read' => [['metric_name' => 'used('], ['metric_name' => 'The graphs read this value as a regular expression: escape its special characters with "\\".']];

        yield 'a service of the wrong shape' => [['service' => ['host_id' => 'web']], ['service.host_id' => 'This value should be of type int|null.']];

        yield 'legend values of the wrong shape' => [['legend_values' => ['minimum' => 'yes']], ['legend_values.minimum' => 'This value should be of type bool|null.']];

        yield 'a comment over the byte limit in fewer characters' => [
            ['comment' => str_repeat('é', intdiv(GraphCurveComment::MAX_LENGTH, 2) + 1)],
            ['comment' => 'This value is too long. It should have 65535 bytes or less.'],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $violations
     */
    #[DataProvider('refusedChanges')]
    public function testARefusedChangeIsReportedPerField(array $payload, array $violations): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $this->login();

        $response = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => $payload]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($violations, $this->violations($response->toArray(false)));
    }

    public function testAUserKeepsTheHiddenServiceOfACurveWhileEditingTheRest(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService($hostId, 'ping');
        $id = $this->insertCurve("{$this->tag} rta", ['host_id' => $hostId, 'service_id' => $serviceId]);
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);

        $body = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => [
            'service' => ['host_id' => $hostId, 'service_id' => $serviceId],
            'transparency' => 10,
        ]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(10, $body['transparency']);
        self::assertSame($serviceId, $this->storedCurve($id)['service_id']);
    }

    public function testSwitchingBackToAManualLineRestoresItsColour(): void
    {
        $id = $this->insertCurve("{$this->tag} rta", ['ds_color_line_mode' => '0', 'ds_color_line' => '#FF0000']);
        $this->login();

        $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['color_mode' => 'random']]);
        $body = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['color_mode' => 'manual']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame('#FF0000', $body['line_color']);
    }

    public function testTheAreaFollowsTheLineColourItHasNoneOfItsOwn(): void
    {
        $id = $this->insertCurve("{$this->tag} rta", ['ds_color_line_mode' => '0', 'ds_color_line' => '#FF0000', 'ds_filled' => '1', 'ds_color_area' => '#FF0000']);
        $this->login();

        $body = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['line_color' => '#00FF00']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertArrayNotHasKey('area_color', $body);
        self::assertSame('#00FF00', $this->storedCurve($id)['ds_color_area']);

        $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['color_mode' => 'random']]);

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->storedCurve($id)['ds_color_area'], 'the graphs fill it with the colour they pick');
    }

    public function testEditingTheCommentKeepsTheValuesLegacyStoredInAFormTheApiCannotExpress(): void
    {
        $legacy = ['ds_color_line_mode' => '0', 'ds_color_line' => '#FF000080', 'ds_filled' => '1', 'ds_color_area' => '#00FF0080', 'ds_transparency' => '50%'];
        $id = $this->insertCurve("{$this->tag} rta", $legacy);
        $this->login();

        $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['comment' => 'edited']]);

        self::assertResponseStatusCodeSame(200);
        $stored = $this->storedCurve($id);
        self::assertEquals($legacy, array_intersect_key($stored, $legacy));
        self::assertSame('edited', $stored['comment']);
    }

    public function testEditingACurveThatBecameTheDefaultMeanwhileKeepsIt(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $this->login();
        $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['is_default' => true]]);

        // a form opened before, which leaves the flag out as it did not change it
        $body = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['comment' => 'edited']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($body['is_default']);
        self::assertSame('edited', $body['comment']);
    }

    public function testTheDefaultCurveCannotBeUnsetByItself(): void
    {
        $defaultId = $this->defaultCurveId();
        $this->login();

        $response = $this->request('PATCH', self::URI . $defaultId, ['headers' => self::PATCH_HEADERS, 'json' => ['is_default' => false]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['is_default' => 'Another curve must be made the default first.'], $this->violations($response->toArray(false)));
    }

    public function testANameTakenInTheScopeIsAConflict(): void
    {
        $this->insertCurve("{$this->tag} taken");
        $id = $this->insertCurve("{$this->tag} rta");
        $this->login();

        $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['name' => "{$this->tag} taken"]]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testAnUnknownCurveIsNotFound(): void
    {
        $this->login();

        $this->request('PATCH', self::URI . '999999999', ['headers' => self::PATCH_HEADERS, 'json' => ['transparency' => 10]]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $response = $this->request('PATCH', self::URI . $id, ['headers' => self::PATCH_HEADERS, 'json' => ['transparency' => 10]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to update graph curves', $response->toArray(false)['message']);
    }
}
