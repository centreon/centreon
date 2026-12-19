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
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphCurveApiTestTrait;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

/**
 * The HTTP wiring of creating a curve: route, access gates, validation and the statuses of the handler's rules.
 */
final class CreateGraphCurveProcessorTest extends ApiTestCase
{
    use GraphCurveApiTestTrait;
    private const URI = '/api/configuration/graph_curves';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphCurveFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('POST', self::URI, ['json' => ['name' => 'a', 'metric_name' => 'a']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItCreatesACurveAndAnswersItsReadShape(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService($hostId, 'ping');
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => [
            'name' => "  {$this->tag} rta ",
            'metric_name' => "{$this->tag}_rta",
            'service' => ['host_id' => $hostId, 'service_id' => $serviceId],
            'legend' => 'Round trip',
            'color_mode' => 'manual',
            'line_color' => '#FF0000',
            'is_filled' => true,
            'transparency' => 30,
            'is_inverted' => true,
            'is_stacked' => true,
            'order' => 2,
            'legend_values' => ['minimum' => true, 'maximum' => false, 'average' => true],
            'round_min_max' => true,
            'comment' => 'note',
        ]]);

        self::assertResponseStatusCodeSame(201);
        $body = $response->toArray();
        self::assertIsInt($body['id']);
        self::assertSame("/api/configuration/graph_curves/{$body['id']}", $body['@id']);
        self::assertSame([
            'id' => $body['id'],
            'name' => "{$this->tag} rta",
            'metric_name' => "{$this->tag}_rta",
            'service' => ['host_id' => $hostId, 'service_id' => $serviceId, 'host_name' => "web-{$this->tag}", 'service_name' => 'ping'],
            'legend' => 'Round trip',
            'color_mode' => 'manual',
            'line_color' => '#FF0000',
            'is_filled' => true,
            'transparency' => 30,
            'is_inverted' => true,
            'is_stacked' => true,
            'order' => 2,
            'legend_values' => ['minimum' => true, 'maximum' => false, 'average' => true],
            'round_min_max' => true,
            'is_default' => false,
            'comment' => 'note',
        ], $this->withoutJsonLdKeys($body));
        $stored = $this->storedCurve($body['id']);
        self::assertSame(['1', '0', 1], [$stored['ds_last'], $stored['ds_total'], $stored['ds_tickness']]);
        self::assertSame('#FF0000', $stored['ds_color_area'], 'an area without colour of its own is stored with the line colour, as legacy does');
    }

    public function testOnlyTheNameAndTheMetricAreRequired(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} rta", 'metric_name' => "{$this->tag}_rta*"]])->toArray();

        self::assertResponseStatusCodeSame(201);
        // a null value is left out, as by every configuration resource
        self::assertSame([
            'id' => $body['id'],
            'name' => "{$this->tag} rta",
            'metric_name' => "{$this->tag}_rta*",
            'color_mode' => 'random',
            'is_filled' => false,
            'transparency' => 80,
            'is_inverted' => false,
            'is_stacked' => false,
            'legend_values' => ['minimum' => false, 'maximum' => false, 'average' => true],
            'round_min_max' => false,
            'is_default' => false,
        ], $this->withoutJsonLdKeys($body));
    }

    public function testANewDefaultReplacesTheCurrentOne(): void
    {
        $previousDefaultId = $this->defaultCurveId();
        $this->login();

        $body = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} default", 'metric_name' => "{$this->tag}_x", 'legend' => 'ignored', 'is_default' => true]])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertTrue($body['is_default']);
        self::assertArrayNotHasKey('legend', $body);
        self::assertSame('0', $this->storedCurve($previousDefaultId)['default_tpl1']);
        self::assertSame($body['id'], $this->defaultCurveId());
    }

    public function testInvalidValuesAreReportedPerField(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => [
            'name' => ' ',
            'metric_name' => 'a<b>',
            'service' => ['host_id' => 0],
            'legend' => "line\nbreak",
            'color_mode' => 'manual',
            'area_color' => 'blue',
            'transparency' => 101,
            'order' => 0,
            'legend_values' => ['minimum' => true],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([
            'area_color' => 'This value must be a colour written "#RRGGBB".',
            'legend' => 'This value must not contain "<", ">" nor control characters.',
            'legend_values.average' => 'This value should not be null.',
            'legend_values.maximum' => 'This value should not be null.',
            'line_color' => 'A line colour is required when the colour mode is manual.',
            'metric_name' => 'This value must not contain "<", ">" nor control characters.',
            'name' => 'This value should not be blank.',
            'order' => 'This value should be between 1 and 100.',
            'service.host_id' => 'This value should be positive.',
            'service.service_id' => 'This value should not be null.',
            'transparency' => 'This value should be between 1 and 100.',
        ], $this->violations($response->toArray(false)));
    }

    public function testAMetricNameTheGraphsCannotReadIsRejected(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} disk", 'metric_name' => 'disk[1']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            ['metric_name' => 'The graphs read this value as a regular expression: escape its special characters with "\\".'],
            $this->violations($response->toArray(false)),
        );
    }

    public function testTheCommentIsBoundInBytes(): void
    {
        $this->login();
        $atTheLimit = str_repeat('é', intdiv(GraphCurveComment::MAX_LENGTH, 2)) . 'a';

        $response = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} over", 'metric_name' => "{$this->tag}_over", 'comment' => $atTheLimit . 'a']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['comment' => 'This value is too long. It should have 65535 bytes or less.'], $this->violations($response->toArray(false)));

        $body = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} at", 'metric_name' => "{$this->tag}_at", 'comment' => $atTheLimit]])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame($atTheLimit, $body['comment']);
    }

    public function testAFilledAreaOfARandomLineIsLeftForTheGraphsToColour(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['json' => [
            'name' => "{$this->tag} rta",
            'metric_name' => "{$this->tag}_rta",
            'line_color' => '#FF0000',
            'is_filled' => true,
        ]])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertArrayNotHasKey('area_color', $body);
        Assert::integer($body['id']);
        self::assertNull($this->storedCurve($body['id'])['ds_color_area']);
    }

    public function testAnUnknownColourModeIsRejected(): void
    {
        $this->login();

        $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} rta", 'metric_name' => "{$this->tag}_rta", 'color_mode' => 'rainbow']]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAServiceTheUserCannotSeeIsReportedOnTheServiceField(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService($hostId, 'ping');
        $otherServiceId = $this->insertService($hostId, 'http');
        $accessGroupId = $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);
        $this->grantService($accessGroupId, $hostId, $otherServiceId);

        $response = $this->request('POST', self::URI, ['json' => [
            'name' => "{$this->tag} rta",
            'metric_name' => "{$this->tag}_rta",
            'service' => ['host_id' => $hostId, 'service_id' => $serviceId],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['service' => 'The service does not exist on this host, or you are not allowed to access it.'], $this->violations($response->toArray(false)));

        $this->request('POST', self::URI, ['json' => [
            'name' => "{$this->tag} http",
            'metric_name' => "{$this->tag}_rta",
            'service' => ['host_id' => $hostId, 'service_id' => $otherServiceId],
        ]]);
        self::assertResponseStatusCodeSame(201);
    }

    public function testANameTakenInTheScopeIsAConflict(): void
    {
        $this->insertCurve("{$this->tag} rta");
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => mb_strtoupper("{$this->tag} rta"), 'metric_name' => "{$this->tag}_other"]]);

        self::assertResponseStatusCodeSame(409);
        $message = $response->toArray(false)['message'];
        self::assertIsString($message);
        self::assertStringContainsString('already exists for this scope', $message);
    }

    public function testAMetricStyledInTheScopeIsAConflict(): void
    {
        $this->insertCurve("{$this->tag} rta", ['ds_name' => "{$this->tag}_rta"]);
        $this->login();

        $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} other", 'metric_name' => "{$this->tag}_rta"]]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $response = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} rta", 'metric_name' => "{$this->tag}_rta"]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to create graph curves', $response->toArray(false)['message']);
    }

    public function testAUserWithThePageReadWriteCreatesACurve(): void
    {
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);

        $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} rta", 'metric_name' => "{$this->tag}_rta"]]);

        self::assertResponseStatusCodeSame(201);
    }
}
