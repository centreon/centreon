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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate;

use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphTemplateApiTestTrait;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of creating a template: route, access gates, validation and the statuses of the handler's rules.
 */
final class CreateGraphTemplateProcessorTest extends ApiTestCase
{
    use GraphTemplateApiTestTrait;
    private const URI = '/api/configuration/graph_templates';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphTemplateFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('POST', self::URI, ['json' => ['name' => 'a']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItCreatesATemplateAndAnswersItsReadShape(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => [
            'name' => "  {$this->tag} storage ",
            'base' => 1024,
            'minimum_value' => 0,
            'comment' => 'disks',
        ]]);

        self::assertResponseStatusCodeSame(201);
        $body = $response->toArray();
        self::assertIsInt($body['id']);
        self::assertSame("/api/configuration/graph_templates/{$body['id']}", $body['@id']);
        self::assertSame([
            'id' => $body['id'],
            'name' => "{$this->tag} storage",
            'base' => 1024,
            'minimum_value' => 0,
            'is_default' => false,
            'comment' => 'disks',
            'usage' => ['services' => 0, 'meta_services' => 0, 'commands' => 0],
        ], $this->withoutJsonLdKeys($body));
        $stored = $this->storedGraphTemplate($body['id']);
        self::assertSame(
            ["{$this->tag} storage", 550, 140, '0', '1'],
            [$stored['vertical_label'], $stored['width'], $stored['height'], $stored['split_component'], $stored['scaled']],
        );
    }

    public function testOnlyTheNameIsRequired(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} a"]])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame([
            'id' => $body['id'],
            'name' => "{$this->tag} a",
            'base' => 1000,
            'is_default' => false,
            'usage' => ['services' => 0, 'meta_services' => 0, 'commands' => 0],
        ], $this->withoutJsonLdKeys($body));
    }

    public function testANewDefaultReplacesTheCurrentOne(): void
    {
        $previousDefaultId = $this->defaultGraphTemplateId();
        $this->login();

        $body = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} default", 'is_default' => true]])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertTrue($body['is_default']);
        self::assertSame('0', $this->storedGraphTemplate($previousDefaultId)['default_tpl1']);
        self::assertSame($body['id'], $this->defaultGraphTemplateId());
    }

    public function testInvalidValuesAreReportedPerField(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => [
            'name' => 'a<b>',
            'minimum_value' => 1.0E+16,
            'comment' => str_repeat('a', 65536),
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([
            'comment' => 'This value is too long. It should have 65535 characters or less.',
            'minimum_value' => 'This value should be between -1.0E+15 and 1.0E+15.',
            'name' => 'This value must not contain "<", ">" nor control characters.',
        ], $this->violations($response->toArray(false)));
    }

    public function testABlankNameAndAnUnknownBaseAreRefused(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => ' ']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['name' => 'This value should not be blank.'], $this->violations($response->toArray(false)));

        $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} a", 'base' => 1000000]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testANameTakenIsAConflict(): void
    {
        $this->insertGraphTemplate("{$this->tag} storage");
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['name' => mb_strtoupper("{$this->tag} storage")]]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(
            sprintf("A graph template named '%s' already exists.", mb_strtoupper("{$this->tag} storage")),
            $response->toArray(false)['message'],
        );
    }

    public function testANameLegacyStoredHtmlEncodedIsTaken(): void
    {
        $this->insertGraphTemplate(htmlentities("{$this->tag} Mémoire & swap", ENT_QUOTES, 'UTF-8'));
        $this->login();

        $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} Mémoire & swap"]]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testTheCommentIsBoundedInBytes(): void
    {
        $this->login();

        // 'é' takes two bytes
        $response = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} a", 'comment' => str_repeat('é', 32768)]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['comment'], array_keys($this->violations($response->toArray(false))));

        $body = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} a", 'comment' => str_repeat('é', 32767) . 'a']])->toArray();
        self::assertResponseStatusCodeSame(201);
        self::assertIsInt($body['id']);
        self::assertSame(str_repeat('é', 32767) . 'a', $this->storedGraphTemplate($body['id'])['comment']);
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_ONLY);

        $response = $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} a"]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to create graph templates', $response->toArray(false)['message']);
    }

    public function testAUserWithThePageReadWriteCreatesATemplate(): void
    {
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_WRITE);

        $this->request('POST', self::URI, ['json' => ['name' => "{$this->tag} a"]]);

        self::assertResponseStatusCodeSame(201);
    }
}
