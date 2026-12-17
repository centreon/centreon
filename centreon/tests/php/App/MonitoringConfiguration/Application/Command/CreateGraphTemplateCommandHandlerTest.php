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

use App\MonitoringConfiguration\Application\Command\CreateGraphTemplateCommand;
use App\MonitoringConfiguration\Application\Command\CreateGraphTemplateCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateAlreadyExistsException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphTemplateRepository;

final class CreateGraphTemplateCommandHandlerTest extends TestCase
{
    private FakeGraphTemplateRepository $repository;

    private CreateGraphTemplateCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphTemplateRepository();
        $this->repository->store(new GraphTemplate(new GraphTemplateId(1), new GraphTemplateName('Default_Graph'), isDefault: true));

        $this->handler = new CreateGraphTemplateCommandHandler($this->repository);
    }

    public function testItCreatesATemplate(): void
    {
        $template = ($this->handler)(new CreateGraphTemplateCommand(
            name: new GraphTemplateName('Storage'),
            base: GraphTemplateBaseEnum::Binary,
            minimumValue: 0.0,
            comment: new GraphTemplateComment('disks'),
        ));

        self::assertSame(2, $template->id()->value);
        self::assertSame($template, $this->repository->templates[2]);
        self::assertSame(GraphTemplateBaseEnum::Binary, $template->base);
        self::assertSame(0.0, $template->minimumValue);
        self::assertFalse($template->isDefault);
        self::assertSame([], $this->repository->withdrawals, 'the current default stays');
        self::assertTrue($this->repository->templates[1]->isDefault);
    }

    public function testANewDefaultReplacesTheCurrentOne(): void
    {
        $template = ($this->handler)(new CreateGraphTemplateCommand(name: new GraphTemplateName('Storage'), isDefault: true));

        self::assertTrue($template->isDefault);
        self::assertSame([null], $this->repository->withdrawals);
        self::assertFalse($this->repository->templates[1]->isDefault);
    }

    public function testANameTakenIsAConflict(): void
    {
        try {
            ($this->handler)(new CreateGraphTemplateCommand(name: new GraphTemplateName('DEFAULT_graph'), isDefault: true));
            self::fail('The name is taken.');
        } catch (GraphTemplateAlreadyExistsException $exception) {
            self::assertSame(['name' => 'DEFAULT_graph'], $exception->criteria);
        }

        self::assertCount(1, $this->repository->templates);
        self::assertSame([], $this->repository->withdrawals);
    }
}
