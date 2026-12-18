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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\App\Monitoring\Infrastructure\ApiPlatform\CommentsApiTestTrait;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of adding comments: route, access gates, validation and the engine commands written. The rules
 * themselves are pinned by the voter, validator, handler and sender unit tests.
 */
final class AddCommentsProcessorTest extends ApiTestCase
{
    use CommentsApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/comments';

    private Connection $connection;

    private int $pollerId;

    private int $hostId;

    private int $serviceId;

    private string $hostName;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->pollerId = $this->insertPoller();
        $this->hostName = 'web-' . bin2hex(random_bytes(4));
        $this->hostId = $this->insertHost($this->hostName, $this->pollerId);
        $this->serviceId = $this->insertService($this->hostId, 'ping', displayName: 'Ping');

        $this->useTestVarLibDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTestVarLibDirectory();

        parent::tearDown();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->add([['host_id' => $this->hostId]]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItAsksTheEnginesToCommentEveryResource(): void
    {
        $this->login();
        $notBefore = time();

        $response = $this->add([['host_id' => $this->hostId], ['host_id' => $this->hostId, 'service_id' => $this->serviceId]], text: '  Disk replaced; back at 9am ', persistent: false);

        self::assertResponseStatusCodeSame(202);
        self::assertSame('', $response->getContent());
        self::assertSame(
            [
                "EXTERNALCMD:{$this->pollerId}:[<ts>] ADD_HOST_COMMENT;{$this->hostName};0;admin;Disk replaced; back at 9am",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] ADD_SVC_COMMENT;{$this->hostName};ping;0;admin;Disk replaced; back at 9am",
            ],
            $this->sentCommands($notBefore),
        );
        self::assertCount(1, $this->centcoreEntries());
    }

    public function testACommentIsPersistentByDefault(): void
    {
        $this->login();
        $notBefore = time();

        $this->request('POST', self::URI, ['json' => ['resources' => [['host_id' => $this->hostId]], 'text' => 'Rebooting']]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] ADD_HOST_COMMENT;{$this->hostName};1;admin;Rebooting"], $this->sentCommands($notBefore));
    }

    public function testARestrictedUserWithTheRightsCommentsWhatItsAccessGroupsGrant(): void
    {
        $user = $this->loginAsCommentUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS, self::COMMENT_SERVICES]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);
        $notBefore = time();

        $this->add([['host_id' => $this->hostId, 'service_id' => $this->serviceId]]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(
            ["EXTERNALCMD:{$this->pollerId}:[<ts>] ADD_SVC_COMMENT;{$this->hostName};ping;1;{$user['alias']};Disk replaced"],
            $this->sentCommands($notBefore),
        );
    }

    /**
     * @return iterable<string, array{int|null, list<string>, bool, bool, string}>
     */
    public static function provideMissingRights(): iterable
    {
        yield 'without the page' => [null, [self::COMMENT_HOSTS, self::COMMENT_SERVICES], true, false, 'You are not allowed to add comments'];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY, [self::COMMENT_HOSTS, self::COMMENT_SERVICES], true, false, 'You are not allowed to add comments'];

        yield 'a host without the host right' => [self::ACL_ACCESS_READ_WRITE, [self::COMMENT_SERVICES], true, false, 'You are not allowed to comment these resources'];

        yield 'a service without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS], false, true, 'You are not allowed to comment these resources'];

        yield 'a host and a service without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS], true, true, 'You are not allowed to comment these resources'];
    }

    /**
     * @param list<string> $actions
     */
    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRights(?int $accessRight, array $actions, bool $host, bool $service, string $message): void
    {
        $user = $this->loginAsCommentUser($this->connection, $accessRight, $actions);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);
        $resources = [];
        if ($host) {
            $resources[] = ['host_id' => $this->hostId];
        }
        if ($service) {
            $resources[] = ['host_id' => $this->hostId, 'service_id' => $this->serviceId];
        }

        $response = $this->add($resources);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($message, $response->toArray(false)['message']);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidInputs(): iterable
    {
        yield 'empty text' => [['text' => '   '], '[text] This value should not be blank.'];

        yield 'text on two lines' => [['text' => "first line\nsecond line"], '[text] The comment must hold on one line, without control characters.'];

        yield 'no resource' => [['resources' => []], '[resources] This collection should contain 1 element or more.'];

        yield 'a host id that is not positive' => [['resources' => [['host_id' => 0]]], '[resources[0].host_id] This value should be positive.'];

        // the length is counted in characters, as the domain counts it, not in bytes
        yield 'text longer than the maximum' => [['text' => str_repeat('é', 4097)], '[text] This value is too long. It should have 4096 characters or less.'];

        yield 'an unknown service' => [['resources' => [['host_id' => 1, 'service_id' => 2_100_000_000]]], '[resources] One or more resources do not exist or are not accessible.'];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testAnInvalidInputIsRefused(array $input, string $message): void
    {
        $this->login();

        $this->request('POST', self::URI, ['json' => [...['resources' => [['host_id' => $this->hostId]], 'text' => 'Rebooting'], ...$input]]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => $message . "\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideMistypedInputs(): iterable
    {
        yield 'a host id given as a string' => [['resources' => [['host_id' => '12']]]];

        yield 'persistent given as a string' => [['persistent' => 'yes']];

        yield 'resources given as an object' => [['resources' => ['host_id' => 12]]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideMistypedInputs')]
    public function testAMistypedInputIsRefused(array $input): void
    {
        $this->login();

        $this->request('POST', self::URI, ['json' => [...['resources' => [['host_id' => $this->hostId]], 'text' => 'Rebooting'], ...$input]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnsupportedContentTypes(): iterable
    {
        yield 'plain text' => ['text/plain', '{"resources":[{"host_id":1}],"text":"Rebooting"}'];

        yield 'form' => ['application/x-www-form-urlencoded', 'resources[0][host_id]=1&text=Rebooting'];
    }

    #[DataProvider('provideUnsupportedContentTypes')]
    public function testABodyNotInJsonIsRefused(string $contentType, string $body): void
    {
        $this->login();

        $this->request('POST', self::URI, ['headers' => ['Content-Type' => $contentType], 'body' => $body]);

        self::assertResponseStatusCodeSame(415);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAnAuthorAliasHoldingAControlCharacterIsRefused(): void
    {
        $alias = "cmt\t" . bin2hex(random_bytes(4));
        self::createApiUser($this->connection, $alias, admin: true);
        $this->login($alias);

        $this->add([['host_id' => $this->hostId]]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals([
            'code' => 0,
            'message' => 'The comments cannot be signed with your alias: it holds a control character. Nothing was sent.',
        ]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testMoreTargetsThanTheMaximumAreRefused(): void
    {
        $this->login();

        $this->add(array_fill(0, 501, ['host_id' => $this->hostId]));

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[resources] This collection should contain 500 elements or less.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testATextOfTheMaximumLengthInMultibyteCharactersIsAccepted(): void
    {
        $text = str_repeat('é', 4096);
        $this->login();
        $notBefore = time();

        $this->add([['host_id' => $this->hostId]], text: $text);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] ADD_HOST_COMMENT;{$this->hostName};1;admin;{$text}"], $this->sentCommands($notBefore));
    }

    public function testAResourceWhoseNameCannotBeWrittenInACommandIsRefused(): void
    {
        $hostName = 'db;' . bin2hex(random_bytes(4));
        $hostId = $this->insertHost($hostName, $this->pollerId);
        $this->login();

        $this->add([['host_id' => $this->hostId], ['host_id' => $hostId]]);

        self::assertResponseStatusCodeSame(422);
        // a mapped domain exception answers with its own code, 0
        self::assertJsonEquals([
            'code' => 0,
            'message' => "The engines cannot address \"{$hostName}\": its name holds a semicolon or a control character. Nothing was sent.",
        ]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAResourceOutsideTheScopeOfARestrictedUserIsRefusedLikeAnUnknownOne(): void
    {
        $user = $this->loginAsCommentUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS, self::COMMENT_SERVICES]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        // the host is granted, its service is not: nothing is commented
        $this->add([['host_id' => $this->hostId], ['host_id' => $this->hostId, 'service_id' => $this->serviceId]]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[resources] One or more resources do not exist or are not accessible.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAResourceOfADeletedPollerIsRefusedLikeAnUnknownOne(): void
    {
        $deletedPollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['deleted' => 1], ['instance_id' => $deletedPollerId]);
        $hostId = $this->insertHost('gone-' . bin2hex(random_bytes(4)), $deletedPollerId);
        $this->login();

        // no engine would receive the command: nothing is commented, not even the host still monitored
        $this->add([['host_id' => $this->hostId], ['host_id' => $hostId]]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[resources] One or more resources do not exist or are not accessible.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testItAnswersUnavailableWhenTheCommandsCannotBeHandedToTheEngines(): void
    {
        $this->removeCentcoreDirectory();
        $this->login();

        $this->add([['host_id' => $this->hostId]]);

        self::assertResponseStatusCodeSame(503);
    }

    /**
     * @param list<array<string, int>> $resources
     */
    private function add(array $resources, string $text = 'Disk replaced', bool $persistent = true): ResponseInterface
    {
        return $this->request('POST', self::URI, ['json' => ['resources' => $resources, 'text' => $text, 'persistent' => $persistent]]);
    }
}
