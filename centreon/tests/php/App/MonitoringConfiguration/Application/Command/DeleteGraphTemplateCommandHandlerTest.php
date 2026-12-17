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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\DeleteGraphTemplateCommand;
use App\MonitoringConfiguration\Application\Command\DeleteGraphTemplateCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Exception\DefaultGraphTemplateCanNotBeDeletedException;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphTemplateRepository;

final class DeleteGraphTemplateCommandHandlerTest extends TestCase
{
    private FakeGraphTemplateRepository $repository;

    private DeleteGraphTemplateCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphTemplateRepository();
        $this->repository->store(new GraphTemplate(new GraphTemplateId(1), new GraphTemplateName('Default_Graph'), isDefault: true));
        $this->repository->store(new GraphTemplate(new GraphTemplateId(2), new GraphTemplateName('Storage')));

        $this->handler = new DeleteGraphTemplateCommandHandler($this->repository);
    }

    public function testItDeletesATemplate(): void
    {
        ($this->handler)(new DeleteGraphTemplateCommand(new GraphTemplateId(2)));

        self::assertSame([1], array_keys($this->repository->templates));
    }

    public function testTheDefaultTemplateCannotBeDeleted(): void
    {
        try {
            ($this->handler)(new DeleteGraphTemplateCommand(new GraphTemplateId(1)));
            self::fail('The default template cannot be deleted.');
        } catch (DefaultGraphTemplateCanNotBeDeletedException $exception) {
            self::assertSame(['id' => 1], $exception->criteria);
        }

        self::assertCount(2, $this->repository->templates);
    }

    public function testATemplateMadeTheDefaultOnceReadIsNotDeleted(): void
    {
        $this->repository->beforeDelete = function (): void {
            $this->repository->makeDefault(new GraphTemplateId(2));
        };

        try {
            ($this->handler)(new DeleteGraphTemplateCommand(new GraphTemplateId(2)));
            self::fail('The default template cannot be deleted.');
        } catch (DefaultGraphTemplateCanNotBeDeletedException $exception) {
            self::assertSame(['id' => 2], $exception->criteria);
        }

        self::assertCount(2, $this->repository->templates);
    }

    public function testATemplateDeletedOnceReadIsNotFound(): void
    {
        $this->repository->beforeDelete = function (): void {
            unset($this->repository->templates[2]);
        };

        $this->expectException(GraphTemplateNotFoundException::class);

        ($this->handler)(new DeleteGraphTemplateCommand(new GraphTemplateId(2)));
    }

    public function testAnUnknownTemplateIsNotFound(): void
    {
        $this->expectException(GraphTemplateNotFoundException::class);

        ($this->handler)(new DeleteGraphTemplateCommand(new GraphTemplateId(99)));
    }
}
