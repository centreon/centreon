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

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphTemplateApiTestTrait;
use Tests\App\Shared\ApiTestCase;

final class PatchGraphTemplateProcessorTest extends ApiTestCase
{
    use GraphTemplateApiTestTrait;
    private const URI = '/api/configuration/graph_templates/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphTemplateFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->patch(1, ['name' => 'a']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAKeyLeftOutIsLeftUntouchedAndNullClears(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a", [
            'vertical_label' => 'Bytes', 'base' => 1024, 'lower_limit' => 0, 'upper_limit' => 99, 'comment' => 'note',
        ]);
        $this->command($id);
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_WRITE);

        $body = $this->patch($id, ['name' => " {$this->tag} b ", 'minimum_value' => null, 'comment' => null])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            'id' => $id,
            'name' => "{$this->tag} b",
            'base' => 1024,
            'is_default' => false,
            'usage' => ['services' => 0, 'meta_services' => 0, 'commands' => 1],
        ], $this->withoutJsonLdKeys($body));
        $stored = $this->storedGraphTemplate($id);
        self::assertSame(['Bytes', 99.0, null, null], [$stored['vertical_label'], $stored['upper_limit'], $stored['lower_limit'], $stored['comment']]);
    }

    public function testMakingATemplateTheDefaultReplacesTheCurrentOne(): void
    {
        $previousDefaultId = $this->defaultGraphTemplateId();
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->login();

        $body = $this->patch($id, ['is_default' => true])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($body['is_default']);
        self::assertSame('0', $this->storedGraphTemplate($previousDefaultId)['default_tpl1']);
        self::assertSame($id, $this->defaultGraphTemplateId());
    }

    public function testTheDefaultTemplateCannotBeUnsetByItself(): void
    {
        $id = $this->defaultGraphTemplateId();
        $this->login();

        $response = $this->patch($id, ['is_default' => false]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['is_default' => 'Another graph template must be made the default first.'], $this->violations($response->toArray(false)));
        self::assertSame('1', $this->storedGraphTemplate($id)['default_tpl1']);
    }

    public function testAKeyThatCannotBeNullIsRefusedAsNull(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->login();

        $response = $this->patch($id, ['name' => null, 'base' => null, 'is_default' => null]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['base', 'is_default', 'name'], array_keys($this->violations($response->toArray(false))));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidValues(): iterable
    {
        $forbidden = ['name' => 'This value must not contain "<", ">" nor control characters.'];

        yield 'blank name' => [['name' => ' '], ['name' => 'This value should not be blank.']];

        yield 'name too long' => [['name' => str_repeat('é', 201)], ['name' => 'This value is too long. It should have 200 characters or less.']];

        yield 'name with "<"' => [['name' => 'a<b'], $forbidden];

        yield 'name with ">"' => [['name' => 'a>b'], $forbidden];

        yield 'name with a control character' => [['name' => "a\tb"], $forbidden];

        yield 'minimum value too high' => [['minimum_value' => 1.0E+16], ['minimum_value' => 'This value should be between -1.0E+15 and 1.0E+15.']];

        yield 'minimum value too low' => [['minimum_value' => -1.0E+16], ['minimum_value' => 'This value should be between -1.0E+15 and 1.0E+15.']];

        // 'é' takes two bytes: 65536 bytes
        yield 'comment too long' => [['comment' => str_repeat('é', 32768)], ['comment' => 'This value is too long. It should have 65535 characters or less.']];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $expected
     */
    #[DataProvider('invalidValues')]
    public function testAnInvalidValueIsRefused(array $payload, array $expected): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a", ['comment' => 'note']);
        $before = $this->storedGraphTemplate($id);
        $this->login();

        $response = $this->patch($id, $payload);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($expected, $this->violations($response->toArray(false)));
        self::assertSame($before, $this->storedGraphTemplate($id));
    }

    public function testTheBoundsAreAccepted(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->login();

        $name = mb_substr($this->tag . str_repeat('é', 200), 0, 200);
        $this->patch($id, ['name' => $name, 'minimum_value' => -1.0E+15, 'comment' => str_repeat('é', 32767) . 'a']);
        self::assertResponseStatusCodeSame(200);
        $stored = $this->storedGraphTemplate($id);
        self::assertSame([$name, -1.0E+15, str_repeat('é', 32767) . 'a'], [$stored['name'], $stored['lower_limit'], $stored['comment']]);

        $this->patch($id, ['minimum_value' => 1.0E+15]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(1.0E+15, $this->storedGraphTemplate($id)['lower_limit']);
    }

    public function testATemplateLegacyStoredHtmlEncodedIsReadDecodedAndKeepsItsNameWhenNotRenamed(): void
    {
        $storedName = htmlentities("{$this->tag} Mémoire & swap", ENT_QUOTES, 'UTF-8');
        $id = $this->insertGraphTemplate($storedName, ['comment' => htmlentities('a & b', ENT_QUOTES, 'UTF-8')]);
        $this->login();

        $body = $this->patch($id, ['comment' => 'c & d'])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(["{$this->tag} Mémoire & swap", 'c & d'], [$body['name'], $body['comment']]);
        $stored = $this->storedGraphTemplate($id);
        self::assertSame([$storedName, 'c & d'], [$stored['name'], $stored['comment']]);
    }

    public function testANameTakenByAnotherTemplateIsAConflict(): void
    {
        $this->insertGraphTemplate("{$this->tag} a");
        $id = $this->insertGraphTemplate("{$this->tag} b");
        $this->login();

        $this->patch($id, ['name' => "{$this->tag} A"]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testAnUnknownTemplateIsNotFound(): void
    {
        $this->login();

        $this->patch(999999999, ['name' => "{$this->tag} a"]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_ONLY);

        $this->patch($id, ['name' => "{$this->tag} b"]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame("{$this->tag} a", $this->storedGraphTemplate($id)['name']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function patch(int $id, array $payload): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->request('PATCH', self::URI . $id, [
            'json' => $payload,
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);
    }

    private function command(int $graphTemplateId): void
    {
        $this->connection->insert('command', ['command_name' => $this->tag, 'command_line' => 'true', 'graph_id' => $graphTemplateId]);
    }
}
