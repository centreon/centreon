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

namespace Tests\App\Security\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Security\ActivityLogPermissionEnum;
use App\Monitoring\Domain\Security\CommentPermissionEnum;
use App\Monitoring\Domain\Security\DowntimePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostCategoryPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostSeverityPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServiceGroupPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServicePermissionEnum;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Security\ApiAccessPermissionEnum;
use App\Security\Infrastructure\Dbal\CredentialTransformer;
use App\Security\Infrastructure\Dbal\DbalCredentialRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether the contact actually is a Cloud admin is resolved by {@see DbalCredentialRepository}
 * and reaches the transformer as the "is_cloud_admin" row key — the on-premise / Cloud
 * branching itself is covered by DbalCredentialRepositoryTest.
 *
 * @phpstan-import-type RowTypeAlias from DbalCredentialRepository
 */
final class CredentialTransformerTest extends TestCase
{
    #[DataProvider('adminshipProvider')]
    public function testAdminshipIsMappedToRoles(
        bool $contactAdmin,
        bool $isCloudAdmin,
        bool $expectedSuperAdmin,
        bool $expectedCloudAdmin,
    ): void {
        $credential = $this->transform($contactAdmin, $isCloudAdmin);

        self::assertSame($expectedSuperAdmin, $credential->isSuperAdmin());
        self::assertSame($expectedCloudAdmin, $credential->isCloudAdmin());
        self::assertSame($expectedSuperAdmin || $expectedCloudAdmin, $credential->hasUnrestrictedResourceAccess());
    }

    /**
     * @return iterable<string, array{bool, bool, bool, bool}>
     */
    public static function adminshipProvider(): iterable
    {
        yield 'plain contact' => [false, false, false, false];

        yield 'super admin' => [true, false, true, false];

        yield 'cloud admin' => [false, true, false, true];

        yield 'both' => [true, true, true, true];
    }

    /**
     * The legacy "Administration > Logs" page, read-only or read/write, lets its users read every activity log.
     */
    #[DataProvider('logsTopologyProvider')]
    public function testLogsTopologyGrantsActivityLogRead(string $topology): void
    {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, topologyPermissions: [$topology]);

        self::assertTrue($credential->isPermissionGranted(new Permission(ActivityLogPermissionEnum::CanRead->value)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function logsTopologyProvider(): iterable
    {
        yield 'read' => ['ROLE_ADMINISTRATION_LOGS_R'];

        yield 'read/write' => ['ROLE_ADMINISTRATION_LOGS_RW'];
    }

    /**
     * The legacy "Hosts > Categories" topology governs both host categories and host severities,
     * so it maps to the read/write permission of each.
     */
    #[DataProvider('hostCategoriesTopologyProvider')]
    public function testHostCategoriesTopologyGrantsCategoryAndSeverityPermissions(
        string $topology,
        string $expectedCategoryPermission,
        string $expectedSeverityPermission,
    ): void {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, topologyPermissions: [$topology]);

        self::assertTrue($credential->isPermissionGranted(new Permission($expectedCategoryPermission)));
        self::assertTrue($credential->isPermissionGranted(new Permission($expectedSeverityPermission)));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function hostCategoriesTopologyProvider(): iterable
    {
        yield 'read' => [
            'ROLE_CONFIGURATION_HOSTS_CATEGORIES_R',
            HostCategoryPermissionEnum::CanRead->value,
            HostSeverityPermissionEnum::CanRead->value,
        ];

        yield 'read/write' => [
            'ROLE_CONFIGURATION_HOSTS_CATEGORIES_RW',
            HostCategoryPermissionEnum::CanReadAndWrite->value,
            HostSeverityPermissionEnum::CanReadAndWrite->value,
        ];
    }

    /**
     * The legacy "Services > Services by host" topology governs the service form, so it maps to the
     * matching service permission: read-only grants read, read/write grants read/write only.
     */
    #[DataProvider('servicesByHostTopologyProvider')]
    public function testServicesByHostTopologyGrantsServicePermissions(
        string $topology,
        ServicePermissionEnum $expectedPermission,
        ServicePermissionEnum $notExpectedPermission,
    ): void {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, topologyPermissions: [$topology]);

        self::assertTrue($credential->isPermissionGranted(new Permission($expectedPermission->value)));
        self::assertFalse($credential->isPermissionGranted(new Permission($notExpectedPermission->value)));
    }

    /**
     * @return iterable<string, array{string, ServicePermissionEnum, ServicePermissionEnum}>
     */
    public static function servicesByHostTopologyProvider(): iterable
    {
        yield 'read' => [
            'ROLE_CONFIGURATION_SERVICES_SERVICES_BY_HOST_R',
            ServicePermissionEnum::CanRead,
            ServicePermissionEnum::CanReadAndWrite,
        ];

        yield 'read/write' => [
            'ROLE_CONFIGURATION_SERVICES_SERVICES_BY_HOST_RW',
            ServicePermissionEnum::CanReadAndWrite,
            ServicePermissionEnum::CanRead,
        ];
    }

    #[DataProvider('serviceGroupsTopologyProvider')]
    public function testServiceGroupsTopologyGrantsServiceGroupPermissions(
        string $topology,
        ServiceGroupPermissionEnum $expectedPermission,
        ServiceGroupPermissionEnum $notExpectedPermission,
    ): void {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, topologyPermissions: [$topology]);

        self::assertTrue($credential->isPermissionGranted(new Permission($expectedPermission->value)));
        self::assertFalse($credential->isPermissionGranted(new Permission($notExpectedPermission->value)));
    }

    /**
     * @return iterable<string, array{string, ServiceGroupPermissionEnum, ServiceGroupPermissionEnum}>
     */
    public static function serviceGroupsTopologyProvider(): iterable
    {
        yield 'read' => [
            'ROLE_CONFIGURATION_SERVICES_SERVICE_GROUPS_R',
            ServiceGroupPermissionEnum::CanRead,
            ServiceGroupPermissionEnum::CanReadAndWrite,
        ];

        yield 'read/write' => [
            'ROLE_CONFIGURATION_SERVICES_SERVICE_GROUPS_RW',
            ServiceGroupPermissionEnum::CanReadAndWrite,
            ServiceGroupPermissionEnum::CanRead,
        ];
    }

    #[DataProvider('commentsTopologyProvider')]
    public function testCommentsTopologyGrantsCommentPermissions(
        string $topology,
        CommentPermissionEnum $expectedPermission,
        CommentPermissionEnum $notExpectedPermission,
    ): void {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, topologyPermissions: [$topology]);

        self::assertTrue($credential->isPermissionGranted(new Permission($expectedPermission->value)));
        self::assertFalse($credential->isPermissionGranted(new Permission($notExpectedPermission->value)));
    }

    /**
     * @return iterable<string, array{string, CommentPermissionEnum, CommentPermissionEnum}>
     */
    public static function commentsTopologyProvider(): iterable
    {
        yield 'read' => [
            'ROLE_MONITORING_DOWNTIMES_COMMENTS_R',
            CommentPermissionEnum::CanRead,
            CommentPermissionEnum::CanReadAndWrite,
        ];

        yield 'read/write' => [
            'ROLE_MONITORING_DOWNTIMES_COMMENTS_RW',
            CommentPermissionEnum::CanReadAndWrite,
            CommentPermissionEnum::CanRead,
        ];
    }

    /**
     * The legacy comment action rules grant the right to comment each kind of resource.
     */
    #[DataProvider('commentActionRuleProvider')]
    public function testCommentActionRulesGrantTheRightOfTheirKindOfResource(
        string $actionRule,
        CommentPermissionEnum $expectedPermission,
        CommentPermissionEnum $notExpectedPermission,
    ): void {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, actionRules: [$actionRule]);

        self::assertTrue($credential->isPermissionGranted(new Permission($expectedPermission->value)));
        self::assertFalse($credential->isPermissionGranted(new Permission($notExpectedPermission->value)));
    }

    /**
     * @return iterable<string, array{string, CommentPermissionEnum, CommentPermissionEnum}>
     */
    public static function commentActionRuleProvider(): iterable
    {
        yield 'hosts' => ['host_comment', CommentPermissionEnum::CanCommentHosts, CommentPermissionEnum::CanCommentServices];

        yield 'services' => ['service_comment', CommentPermissionEnum::CanCommentServices, CommentPermissionEnum::CanCommentHosts];
    }

    #[DataProvider('downtimesTopologyProvider')]
    public function testDowntimesTopologyGrantsDowntimePermissions(
        string $topology,
        DowntimePermissionEnum $expectedPermission,
        DowntimePermissionEnum $notExpectedPermission,
    ): void {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, topologyPermissions: [$topology]);

        self::assertTrue($credential->isPermissionGranted(new Permission($expectedPermission->value)));
        self::assertFalse($credential->isPermissionGranted(new Permission($notExpectedPermission->value)));
    }

    /**
     * @return iterable<string, array{string, DowntimePermissionEnum, DowntimePermissionEnum}>
     */
    public static function downtimesTopologyProvider(): iterable
    {
        yield 'read' => [
            'ROLE_MONITORING_DOWNTIMES_DOWNTIMES_R',
            DowntimePermissionEnum::CanRead,
            DowntimePermissionEnum::CanReadAndWrite,
        ];

        yield 'read/write' => [
            'ROLE_MONITORING_DOWNTIMES_DOWNTIMES_RW',
            DowntimePermissionEnum::CanReadAndWrite,
            DowntimePermissionEnum::CanRead,
        ];
    }

    /**
     * The legacy downtime action rules grant the right to schedule, and cancel, the downtimes of each kind of
     * resource.
     */
    #[DataProvider('downtimeActionRuleProvider')]
    public function testDowntimeActionRulesGrantTheRightOfTheirKindOfResource(
        string $actionRule,
        DowntimePermissionEnum $expectedPermission,
        DowntimePermissionEnum $notExpectedPermission,
    ): void {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, actionRules: [$actionRule]);

        self::assertTrue($credential->isPermissionGranted(new Permission($expectedPermission->value)));
        self::assertFalse($credential->isPermissionGranted(new Permission($notExpectedPermission->value)));
    }

    /**
     * @return iterable<string, array{string, DowntimePermissionEnum, DowntimePermissionEnum}>
     */
    public static function downtimeActionRuleProvider(): iterable
    {
        yield 'hosts' => ['host_schedule_downtime', DowntimePermissionEnum::CanScheduleHostDowntimes, DowntimePermissionEnum::CanScheduleServiceDowntimes];

        yield 'services' => ['service_schedule_downtime', DowntimePermissionEnum::CanScheduleServiceDowntimes, DowntimePermissionEnum::CanScheduleHostDowntimes];
    }

    public function testResourceAccessManagementReadWriteTopologyGrantsTheRulePermission(): void
    {
        $granted = $this->transform(
            contactAdmin: false,
            isCloudAdmin: false,
            topologyPermissions: ['ROLE_ADMINISTRATION_ACL_RESOURCE_ACCESS_MANAGEMENT_RW'],
        );
        $notGranted = $this->transform(contactAdmin: false, isCloudAdmin: false, topologyPermissions: ['ROLE_CONFIGURATION_SERVICES_SERVICE_GROUPS_RW']);

        $permission = new Permission(ResourceAccessRulePermissionEnum::CanReadAndWrite->value);
        self::assertTrue($granted->isPermissionGranted($permission));
        self::assertFalse($notGranted->isPermissionGranted($permission));
    }

    /**
     * @return iterable<string, array{int|string|null, bool}>
     */
    public static function reachApiRealtimeProvider(): iterable
    {
        yield 'granted' => [1, true];

        yield 'granted, read as a string' => ['1', true];

        yield 'not granted' => [0, false];

        yield 'never set' => [null, false];
    }

    #[DataProvider('reachApiRealtimeProvider')]
    public function testTheReachApiRealtimeRightIsMappedToAPermission(int|string|null $reachApiRealtime, bool $expected): void
    {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false, reachApiRealtime: $reachApiRealtime);

        self::assertSame($expected, $credential->isPermissionGranted(new Permission(ApiAccessPermissionEnum::CanReachRealtimeApi->value)));
    }

    public function testIdentityIsMapped(): void
    {
        $credential = $this->transform(contactAdmin: false, isCloudAdmin: false);

        self::assertSame('jdoe', $credential->identifier->value);
        self::assertSame(42, $credential->userId->value);
        self::assertTrue($credential->active);
    }

    /**
     * @param list<string> $topologyPermissions
     * @param list<string> $actionRules
     */
    private function transform(
        bool $contactAdmin,
        bool $isCloudAdmin,
        array $topologyPermissions = [],
        array $actionRules = [],
        int|string|null $reachApiRealtime = 0,
    ): Credential {
        /** @var RowTypeAlias $row */
        $row = [
            'c_id' => 42,
            'c_alias' => 'jdoe',
            'c_admin' => $contactAdmin ? '1' : '0',
            'c_active' => '1',
            'c_reach_api_rt' => $reachApiRealtime,
            'is_cloud_admin' => $isCloudAdmin,
            'topology_permissions' => $topologyPermissions,
            'action_rules' => $actionRules,
        ];

        return (new CredentialTransformer())->transform($row);
    }
}
