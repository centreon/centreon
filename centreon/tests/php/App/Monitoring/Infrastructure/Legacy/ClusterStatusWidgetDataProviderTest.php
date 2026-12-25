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

namespace Tests\App\Monitoring\Infrastructure\Legacy;

use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Domain\Repository\HostGroupHealthRepository;
use App\Monitoring\Domain\Security\HostGroupHealthPermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth\HostGroupHealthResourceTransformer;
use App\Monitoring\Infrastructure\Legacy\ClusterStatusWidgetDataProvider;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\CredentialNotFoundException;
use App\Security\Domain\Repository\CredentialRepository;
use App\Shared\Domain\Collection;
use Centreon\Domain\Contact\Contact;
use Core\Application\Common\UseCase\ErrorResponse;
use Core\Application\Common\UseCase\ForbiddenResponse;
use Core\Dashboard\Domain\Model\DashboardPanel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class ClusterStatusWidgetDataProviderTest extends TestCase
{
    public const PUBLISHER_ID = 7;

    private ?HostGroupHealthCriteria $criteria = null;

    /** @var list<HostGroupHealth> */
    private array $found = [];

    /** The publisher as the credential repository knows it, null once deleted */
    private ?Credential $publisher;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
        $this->publisher = new Credential(new CredentialIdentifier('publisher'), new UserId(self::PUBLISHER_ID), true);
        $this->publisher->grantPermission(new Permission(HostGroupHealthPermissionEnum::CanRead->value));
    }

    public function testItServesTheClusterStatusWidgetOnly(): void
    {
        $provider = $this->provider();

        self::assertTrue($provider->isValidFor('centreon-widget-clusterstatus'));
        self::assertFalse($provider->isValidFor('centreon-widget-statusgrid'));
    }

    public function testItReadsTheSelectedHostGroupsWithThePublisherAsActor(): void
    {
        $this->provider()->getData($this->panel([
            'data' => [
                'resources' => [
                    ['resourceType' => 'host-group', 'resources' => [['id' => 3, 'name' => 'Linux'], ['id' => '5', 'name' => 'Web']]],
                    ['resourceType' => 'host', 'resources' => [['id' => 9, 'name' => 'web-01']]],
                    ['resourceType' => 'host-group', 'resources' => [['id' => 3, 'name' => 'Linux'], ['id' => 0, 'name' => 'Invalid']]],
                    ['resourceType' => 'host-group', 'resources' => 'Lin.*'],
                ],
            ],
            'options' => ['ignoreHandledProblems' => false],
        ]), $this->contact());

        $criteria = $this->criteria;
        self::assertNotNull($criteria);
        self::assertSame([3, 5], $criteria->getHostGroupIds());
        self::assertFalse($criteria->ignoresHandledProblems());
        self::assertSame(HostGroupHealthCriteria::MAX_HOSTS_PER_GROUP, $criteria->getHostLimit());
        $actor = $this->actorOf($criteria);
        self::assertSame(self::PUBLISHER_ID, $actor->userId->value);
        self::assertFalse($actor->hasUnrestrictedResourceAccess());
    }

    public function testTheAdminFlagComesFromTheStoredCredentialNotFromTheContact(): void
    {
        $admin = (new Contact())->setId(self::PUBLISHER_ID)->setAlias('publisher')->setAdmin(true);

        $this->provider()->getData($this->panel(['data' => $this->linux()]), $admin);

        $criteria = $this->criteria;
        self::assertNotNull($criteria);
        self::assertFalse($this->actorOf($criteria)->hasUnrestrictedResourceAccess());
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('handledProblemsOptions')]
    public function testItIgnoresHandledProblemsUnlessTheOptionSaysOtherwise(array $options, bool $ignores): void
    {
        $this->provider()->getData($this->panel(['data' => $this->linux(), 'options' => $options]), $this->contact());

        self::assertSame($ignores, $this->criteria?->ignoresHandledProblems());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function handledProblemsOptions(): iterable
    {
        yield 'the default of the widget, when absent' => [[], true];

        yield 'not ignored' => [['ignoreHandledProblems' => false], false];

        yield 'ignored' => [['ignoreHandledProblems' => true], true];

        yield 'the default of the widget, when saved as a string' => [['ignoreHandledProblems' => 'false'], true];
    }

    public function testItReadsAtMostTheHostGroupsTheEndpointAccepts(): void
    {
        $resources = array_map(static fn (int $id): array => ['id' => $id, 'name' => "Group {$id}"], range(1, 25));

        $this->provider()->getData(
            $this->panel(['data' => ['resources' => [['resourceType' => 'host-group', 'resources' => $resources]]]]),
            $this->contact(),
        );

        self::assertSame(range(1, HostGroupHealthCriteria::MAX_HOST_GROUPS), $this->criteria?->getHostGroupIds());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('settingsWithoutUsableHostGroup')]
    public function testItAnswersApartThatNoHostGroupIsSelected(array $data): void
    {
        $response = $this->provider()->getData($this->panel(['data' => $data]), $this->contact());

        self::assertInstanceOf(ErrorResponse::class, $response);
        self::assertSame('No host group selected', $response->getMessage());
        self::assertNull($this->criteria);
        self::assertSame(
            [['level' => 'error', 'message' => 'Cluster status widget: the panel selects no usable host group', 'context' => ['user_id' => self::PUBLISHER_ID, 'panel_id' => 1, 'widget' => 'centreon-widget-clusterstatus']]],
            $this->logger->records(),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function settingsWithoutUsableHostGroup(): iterable
    {
        yield 'no resource' => [['resources' => []]];

        yield 'no data' => [[]];

        yield 'a regex selection' => [['resources' => [['resourceType' => 'host-group', 'resources' => 'Lin.*']]]];

        yield 'invalid ids only' => [['resources' => [['resourceType' => 'host-group', 'resources' => [['id' => 0], ['id' => 'web'], 'web']]]]];

        yield 'hosts only' => [['resources' => [['resourceType' => 'host', 'resources' => [['id' => 9, 'name' => 'web-01']]]]]];
    }

    public function testItRefusesAPublisherWhoMayNotReadTheHealthOfHostGroups(): void
    {
        $this->publisher = new Credential(new CredentialIdentifier('publisher'), new UserId(self::PUBLISHER_ID), true);

        $this->assertRefused('The publisher is not allowed to read the health of host groups');
    }

    public function testItRefusesADisabledPublisher(): void
    {
        $this->publisher = new Credential(new CredentialIdentifier('publisher'), new UserId(self::PUBLISHER_ID), false);
        $this->publisher->grantPermission(new Permission(HostGroupHealthPermissionEnum::CanRead->value));

        $this->assertRefused('The publisher is disabled');
    }

    public function testItRefusesADeletedPublisher(): void
    {
        $this->publisher = null;

        $this->assertRefused('The publisher no longer exists');
    }

    /**
     * Disabled and without the permission at once: one record, whose reason does not depend on the order of the
     * permissions.
     */
    public function testItTellsADisabledPublisherWithoutThePermissionAsDisabled(): void
    {
        $this->publisher = new Credential(new CredentialIdentifier('publisher'), new UserId(self::PUBLISHER_ID), false);

        $this->assertRefused('The publisher is disabled');
    }

    public function testItLooksThePublisherUpByIdNotByAlias(): void
    {
        $renamed = (new Contact())->setId(self::PUBLISHER_ID)->setAlias('renamed')->setAdmin(false);

        $data = $this->provider()->getData($this->panel(['data' => $this->linux()]), $renamed);

        self::assertSame(['member' => []], $data);
        $criteria = $this->criteria;
        self::assertNotNull($criteria);
        self::assertSame(self::PUBLISHER_ID, $this->actorOf($criteria)->userId->value);
    }

    public function testItAnswersInTheShapeOfTheEndpointWithoutJsonLd(): void
    {
        $this->found = [
            new HostGroupHealth(
                hostGroupId: new HostGroupId(3),
                name: 'Linux',
                hostCounts: new HostCounts(critical: 1, warning: 0, unknown: 0, pending: 0, okCount: 1),
                hosts: new Collection([
                    new HostHealth(
                        hostId: new HostId(12),
                        name: 'db-01',
                        status: HostStatusEnum::Up,
                        isAcknowledged: false,
                        isInDowntime: true,
                        services: new ServiceCounts(
                            okCount: 2,
                            pending: 0,
                            warning: ProblemCount::none(),
                            critical: new ProblemCount(unhandled: 1, handled: 0),
                            unknown: ProblemCount::none(),
                        ),
                        problems: new Collection([new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, false, false)], ServiceProblem::class),
                        color: HostColorEnum::Critical,
                        isHostDown: false,
                        affectedServices: 1,
                        isPollerRunning: false,
                    ),
                ], HostHealth::class),
                hostsOnStoppedPoller: 1,
            ),
        ];

        $data = $this->provider()->getData($this->panel(['data' => $this->linux()]), $this->contact());

        self::assertSame(
            ['member' => [[
                'id' => 3,
                'name' => 'Linux',
                'total_hosts' => 2,
                'host_counts' => ['critical' => 1, 'warning' => 0, 'unknown' => 0, 'pending' => 0, 'ok' => 1],
                'hosts' => [[
                    'id' => 12,
                    'name' => 'db-01',
                    'status' => 'up',
                    'is_acknowledged' => false,
                    'is_in_downtime' => true,
                    'services' => [
                        'total' => 3,
                        'ok' => 2,
                        'pending' => 0,
                        'warning' => ['unhandled' => 0, 'handled' => 0],
                        'critical' => ['unhandled' => 1, 'handled' => 0],
                        'unknown' => ['unhandled' => 0, 'handled' => 0],
                    ],
                    'problems' => [['name' => 'Disk', 'status' => 'critical', 'is_acknowledged' => false, 'is_in_downtime' => false]],
                    'color' => 'critical',
                    'is_host_down' => false,
                    'affected_services' => 1,
                    'is_poller_running' => false,
                ]],
                'hosts_on_stopped_poller' => 1,
            ]]],
            $data,
        );
    }

    public function testItLogsWhoReadWhichHostGroupsByIdOnly(): void
    {
        $this->found = [new HostGroupHealth(new HostGroupId(3), 'secret-granted', HostCounts::none(), new Collection([], HostHealth::class), 0)];

        $this->provider()->getData($this->panel(['data' => [
            'resources' => [['resourceType' => 'host-group', 'resources' => [['id' => 3, 'name' => 'secret-granted'], ['id' => 5, 'name' => 'secret-other']]]],
        ]]), $this->contact());

        self::assertSame(
            [[
                'level' => 'debug',
                'message' => 'Host group health: read the host groups the publisher may see among the selected ones',
                'context' => ['user_id' => self::PUBLISHER_ID, 'panel_id' => 1, 'requested_host_group_ids' => [3, 5], 'returned_host_group_ids' => [3]],
            ]],
            $this->logger->records(),
        );
        self::assertStringNotContainsString('secret', json_encode($this->logger->records(), flags: JSON_THROW_ON_ERROR));
    }

    /**
     * Called by the repository double, which records the criteria it receives.
     *
     * @return Collection<HostGroupHealth>
     */
    public function found(HostGroupHealthCriteria $criteria): Collection
    {
        $this->criteria = $criteria;

        return new Collection($this->found, HostGroupHealth::class);
    }

    private function provider(): ClusterStatusWidgetDataProvider
    {
        $test = $this;
        $repository = new class ($test) implements HostGroupHealthRepository {
            public function __construct(private ClusterStatusWidgetDataProviderTest $test)
            {
            }

            public function find(HostGroupHealthCriteria $criteria): Collection
            {
                return $this->test->found($criteria);
            }
        };
        $credentials = new class ($this->publisher) implements CredentialRepository {
            public function __construct(private ?Credential $credential)
            {
            }

            public function getByToken(string $token): Credential
            {
                throw new \LogicException('Not used.');
            }

            public function getBySession(string $sessionId): Credential
            {
                throw new \LogicException('Not used.');
            }

            public function getByUsername(string $username): Credential
            {
                throw new \LogicException('Not used: an alias may have changed since the playlist was shared.');
            }

            public function getById(UserId $userId): Credential
            {
                if ($userId->value !== ClusterStatusWidgetDataProviderTest::PUBLISHER_ID) {
                    throw new \LogicException("Unexpected user {$userId}.");
                }

                return $this->credential ?? throw new CredentialNotFoundException(['id' => $userId->value]);
            }
        };
        // the framework serializer as the legacy container configures it: snake_case, with the serializer attributes
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([
            new BackedEnumNormalizer(),
            new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata, new CamelCaseToSnakeCaseNameConverter())),
        ]);

        return new ClusterStatusWidgetDataProvider($repository, new HostGroupHealthResourceTransformer(), $credentials, $serializer, $this->logger);
    }

    /**
     * The actor the criteria resolves its access scopes for, as the repository sees it.
     */
    private function actorOf(HostGroupHealthCriteria $criteria): ActingUser
    {
        $actors = [];
        $criteria->accessScope(
            static function (ActingUser $actor) use (&$actors): AccessScope {
                $actors[] = $actor;

                return AccessScope::unrestricted(HostGroupId::class);
            },
            HostGroupId::class,
        );
        self::assertCount(1, $actors, 'The criteria is scoped to an actor.');

        return $actors[0];
    }

    private function assertRefused(string $reason): void
    {
        $data = $this->provider()->getData($this->panel(['data' => $this->linux()]), $this->contact());

        // the viewer of a public page learns nothing of the publisher's account: the reason is in the log only
        self::assertInstanceOf(ForbiddenResponse::class, $data);
        self::assertSame('Not allowed', $data->getMessage());
        self::assertNull($this->criteria);
        self::assertSame(
            [[
                'level' => 'error',
                'message' => 'Cluster status widget: the publisher is refused',
                'context' => ['reason' => $reason, 'user_id' => self::PUBLISHER_ID, 'panel_id' => 1, 'widget' => 'centreon-widget-clusterstatus'],
            ]],
            $this->logger->records(),
        );
    }

    /**
     * @return array{resources: list<array{resourceType: string, resources: list<array{id: int, name: string}>}>}
     */
    private function linux(): array
    {
        return ['resources' => [['resourceType' => 'host-group', 'resources' => [['id' => 3, 'name' => 'Linux']]]]];
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function panel(array $settings): DashboardPanel
    {
        return new DashboardPanel(1, 'centreon-widget-clusterstatus', 'centreon-widget-clusterstatus', $settings, 0, 0, 4, 4, 2, 2);
    }

    private function contact(): Contact
    {
        return (new Contact())->setId(self::PUBLISHER_ID)->setAlias('publisher')->setAdmin(false);
    }
}
