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

use App\MonitoringConfiguration\Application\Command\PatchGraphTemplateCommand;
use App\MonitoringConfiguration\Application\Command\PatchGraphTemplateCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Exception\DefaultGraphTemplateRequiredException;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphTemplateRepository;

final class PatchGraphTemplateCommandHandlerTest extends TestCase
{
    private FakeGraphTemplateRepository $repository;

    private PatchGraphTemplateCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphTemplateRepository();
        $this->repository->store(new GraphTemplate(new GraphTemplateId(1), new GraphTemplateName('Default_Graph'), isDefault: true));
        $this->repository->store(new GraphTemplate(
            new GraphTemplateId(2),
            new GraphTemplateName('Storage'),
            GraphTemplateBaseEnum::Binary,
            0.0,
            comment: new GraphTemplateComment('disks'),
        ));

        $this->handler = new PatchGraphTemplateCommandHandler($this->repository);
    }

    public function testAKeyLeftOutIsLeftUntouched(): void
    {
        $template = ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(2), name: new GraphTemplateName('Disks')));

        self::assertSame('Disks', $template->name->value);
        self::assertSame(GraphTemplateBaseEnum::Binary, $template->base);
        self::assertSame(0.0, $template->minimumValue);
        self::assertSame('disks', $template->comment?->value);
        self::assertSame($template, $this->repository->templates[2]);
    }

    public function testNullClearsTheOptionalSettings(): void
    {
        $template = ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(2), minimumValue: null, comment: null));

        self::assertNull($template->minimumValue);
        self::assertNull($template->comment);
    }

    public function testMakingATemplateTheDefaultWithdrawsTheCurrentOne(): void
    {
        $template = ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(2), isDefault: true));

        self::assertTrue($template->isDefault);
        self::assertSame([2], $this->repository->withdrawals);
        self::assertFalse($this->repository->templates[1]->isDefault);
    }

    public function testAnEditReadsBackADefaultMadeSinceTheTemplateWasRead(): void
    {
        $this->repository->makeDefault(new GraphTemplateId(2));
        $this->repository->withdrawals = [];

        $template = ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(2), base: GraphTemplateBaseEnum::Binary));

        self::assertTrue($template->isDefault);
        self::assertFalse($this->repository->templates[1]->isDefault);
        self::assertSame([], $this->repository->withdrawals);
    }

    public function testTheDefaultStaysTheDefaultWithoutWithdrawal(): void
    {
        $template = ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(1), isDefault: true, base: GraphTemplateBaseEnum::Binary));

        self::assertTrue($template->isDefault);
        self::assertSame(GraphTemplateBaseEnum::Binary, $template->base);
        self::assertSame([], $this->repository->withdrawals);
    }

    public function testTheDefaultCannotBeUnsetByItself(): void
    {
        try {
            ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(1), isDefault: false));
            self::fail('The default template cannot be unset.');
        } catch (DefaultGraphTemplateRequiredException $exception) {
            self::assertSame(['isDefault' => 1], $exception->criteria);
        }

        self::assertTrue($this->repository->templates[1]->isDefault);
    }

    public function testUnsettingANonDefaultTemplateChangesNothing(): void
    {
        $template = ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(2), isDefault: false));

        self::assertFalse($template->isDefault);
        self::assertSame([], $this->repository->withdrawals);
    }

    public function testANameTakenByAnotherTemplateIsAConflict(): void
    {
        $this->expectException(GraphTemplateAlreadyExistsException::class);

        ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(2), name: new GraphTemplateName('default_graph')));
    }

    public function testItsOwnNameInAnotherCaseIsFree(): void
    {
        $template = ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(2), name: new GraphTemplateName('STORAGE')));

        self::assertSame('STORAGE', $template->name->value);
    }

    public function testAnUnknownTemplateIsNotFound(): void
    {
        $this->expectException(GraphTemplateNotFoundException::class);

        ($this->handler)(new PatchGraphTemplateCommand(new GraphTemplateId(99), isDefault: true));
    }
}
