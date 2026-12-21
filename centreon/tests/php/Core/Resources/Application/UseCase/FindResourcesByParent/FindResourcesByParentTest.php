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

namespace Tests\Core\Resources\Application\UseCase\FindResourcesByParent;

use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Centreon\Domain\Monitoring\ResourceFilter;
use Centreon\Domain\RequestParameters\RequestParameters;
use Core\Contact\Domain\AdminResolver;
use Core\Resources\Application\Repository\FindResourcesResult;
use Core\Resources\Application\Repository\ReadResourceRepositoryInterface;
use Core\Resources\Application\UseCase\FindResourcesByParent\FindResourcesByParent;
use Core\Resources\Application\UseCase\FindResourcesByParent\FindResourcesByParentResponse;
use Core\Security\AccessGroup\Application\Repository\ReadAccessGroupRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class FindResourcesByParentTest extends TestCase
{
    private FindResourcesByParentPresenterStub $presenter;

    private RequestParameters $requestParameters;

    private ReadResourceRepositoryInterface&MockObject $resourcesRepository;

    private FindResourcesByParent $useCase;

    protected function setUp(): void
    {
        $this->presenter = new FindResourcesByParentPresenterStub();
        $this->requestParameters = new RequestParameters();
        $contact = $this->createStub(ContactInterface::class);
        $contact->method('isAdmin')->willReturn(true);
        $accessGroupRepository = $this->createStub(ReadAccessGroupRepositoryInterface::class);
        $this->resourcesRepository = $this->createMock(ReadResourceRepositoryInterface::class);
        $this->useCase = new FindResourcesByParent(
            $this->resourcesRepository,
            $contact,
            $this->requestParameters,
            $accessGroupRepository,
            new \ArrayObject([]),
            new AdminResolver($accessGroupRepository, isCloudPlatform: false),
        );
    }

    /**
     * @param array<string, string> $expectedChildrenSort
     */
    #[DataProvider('provideSorts')]
    public function testServicesArePagedByHostNameThenByRequestedSort(
        string $providedSort,
        array $expectedChildrenSort,
    ): void {
        $this->requestParameters->setSort($providedSort);
        $childrenSort = null;
        $this->resourcesRepository
            ->expects($this->once())
            ->method('findResources')
            ->willReturnCallback(function () use (&$childrenSort): FindResourcesResult {
                $childrenSort = $this->requestParameters->getSort();

                return new FindResourcesResult(resources: [], isApproximate: false);
            });

        ($this->useCase)($this->presenter, new ResourceFilter());

        $this->assertInstanceOf(FindResourcesByParentResponse::class, $this->presenter->data);
        $this->assertSame($expectedChildrenSort, $childrenSort);
    }

    /**
     * @return iterable<string, array{providedSort: string, expectedChildrenSort: array<string, string>}>
     */
    public static function provideSorts(): iterable
    {
        yield 'name ascending' => [
            'providedSort' => '{"name":"asc","last_status_change":"desc"}',
            'expectedChildrenSort' => ['parent_name' => 'ASC', 'parent_id' => 'ASC', 'name' => 'ASC', 'last_status_change' => 'DESC'],
        ];

        yield 'name descending' => [
            'providedSort' => '{"name":"desc"}',
            'expectedChildrenSort' => ['parent_name' => 'DESC', 'parent_id' => 'ASC', 'name' => 'DESC'],
        ];

        yield 'no name' => [
            'providedSort' => '{"status_severity_code":"desc"}',
            'expectedChildrenSort' => ['parent_name' => 'ASC', 'parent_id' => 'ASC', 'status_severity_code' => 'DESC'],
        ];
    }
}
