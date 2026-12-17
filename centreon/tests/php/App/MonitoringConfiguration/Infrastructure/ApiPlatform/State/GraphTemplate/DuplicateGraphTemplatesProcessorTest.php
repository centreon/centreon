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
use Webmozart\Assert\Assert;

final class DuplicateGraphTemplatesProcessorTest extends ApiTestCase
{
    use GraphTemplateApiTestTrait;
    private const URI = '/api/configuration/graph_templates/_duplicate';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphTemplateFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('POST', self::URI, ['json' => ['ids' => [1]]]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItAnswersOneMemberPerCopyAndPerFailure(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a", ['vertical_label' => 'Bytes', 'upper_limit' => 99, 'default_tpl1' => '0']);
        $this->insertGraphTemplate("{$this->tag} a_1");
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_WRITE);

        $body = $this->request('POST', self::URI, ['json' => ['ids' => [$id, 999999999], 'nb_duplicates' => 2]])->toArray();

        self::assertResponseStatusCodeSame(200);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame([204, 204, 404], array_column($member, 'status'));
        self::assertSame('Graph template with ID 999999999 not found', $member[2]['message']);
        self::assertArrayNotHasKey('graph_template', $member[2]);
        self::assertSame(999_999_999, $member[2]['source_id'], 'the template not copied is named');
        self::assertArrayNotHasKey('source_id', $member[0]);

        $copyIds = array_map(fn (array $copy): int => $this->idFromIri($copy['graph_template']), array_slice($member, 0, 2));
        $copies = array_map(fn (int $copyId): array => $this->storedGraphTemplate($copyId), $copyIds);
        self::assertSame(["{$this->tag} a_2", "{$this->tag} a_3"], array_column($copies, 'name'));
        foreach ($copies as $copy) {
            self::assertSame(['Bytes', 99.0, '0'], [$copy['vertical_label'], $copy['upper_limit'], $copy['default_tpl1']]);
        }
    }

    public function testATemplateThatCannotBeCopiedIsNamedInItsMember(): void
    {
        $tooLongId = $this->insertGraphTemplate(mb_substr($this->tag . str_repeat('é', 200), 0, 199));
        // a name legacy stored HTML-encoded holds "<" once decoded
        $forbiddenId = $this->insertGraphTemplate(htmlentities("{$this->tag} <b>", ENT_QUOTES, 'UTF-8'));
        $this->login();

        $member = $this->request('POST', self::URI, ['json' => ['ids' => [$tooLongId, $forbiddenId]]])->toArray()['member'];

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            ['status' => 422, 'message' => "The copies of the graph template with ID {$tooLongId} would have a name longer than 200 characters", 'source_id' => $tooLongId],
            ['status' => 422, 'message' => "The name of the graph template with ID {$forbiddenId} contains \"<\", \">\" or control characters: rename it before duplicating it", 'source_id' => $forbiddenId],
        ], $this->withoutJsonLdKeys($member));
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM giv_graphs_template WHERE name LIKE :tag', ['tag' => "{$this->tag}%\\_1"]), 'no copy is made');
    }

    public function testTheCopyOfATemplateLegacyStoredHtmlEncodedIsNamedAsItReads(): void
    {
        $id = $this->insertGraphTemplate(htmlentities("{$this->tag} Mémoire & swap", ENT_QUOTES, 'UTF-8'));
        // a copy legacy made, HTML-encoded too
        $this->insertGraphTemplate(htmlentities("{$this->tag} Mémoire & swap_1", ENT_QUOTES, 'UTF-8'));
        $this->login();

        $member = $this->request('POST', self::URI, ['json' => ['ids' => [$id]]])->toArray()['member'];

        self::assertResponseStatusCodeSame(200);
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame("{$this->tag} Mémoire & swap_2", $this->storedGraphTemplate($this->idFromIri($member[0]['graph_template']))['name']);
    }

    public function testACopyOfTheDefaultIsNotTheDefault(): void
    {
        $defaultId = $this->defaultGraphTemplateId();
        $this->login();

        $member = $this->request('POST', self::URI, ['json' => ['ids' => [$defaultId]]])->toArray()['member'];

        self::assertResponseStatusCodeSame(200);
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame($defaultId, $this->defaultGraphTemplateId());
        self::assertSame('0', $this->storedGraphTemplate($this->idFromIri($member[0]['graph_template']))['default_tpl1']);
    }

    public function testInvalidInputIsRefused(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['json' => ['ids' => [], 'nb_duplicates' => 0]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['ids', 'nb_duplicates'], array_keys($this->violations($response->toArray(false))));
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_ONLY);

        $this->request('POST', self::URI, ['json' => ['ids' => [$id]]]);

        self::assertResponseStatusCodeSame(403);
    }
}
