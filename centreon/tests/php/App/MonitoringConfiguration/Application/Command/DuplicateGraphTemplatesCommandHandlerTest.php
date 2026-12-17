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

use App\MonitoringConfiguration\Application\Command\DuplicateGraphTemplatesCommand;
use App\MonitoringConfiguration\Application\Command\DuplicateGraphTemplatesCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeGraphTemplateRepository;

final class DuplicateGraphTemplatesCommandHandlerTest extends TestCase
{
    private FakeGraphTemplateRepository $repository;

    private DuplicateGraphTemplatesCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeGraphTemplateRepository();
        $this->repository->store(new GraphTemplate(new GraphTemplateId(1), new GraphTemplateName('Default_Graph'), GraphTemplateBaseEnum::Binary, 0.0, isDefault: true));
        $this->repository->store(new GraphTemplate(new GraphTemplateId(2), new GraphTemplateName('storage_1')));

        $this->handler = new DuplicateGraphTemplatesCommandHandler($this->repository);
    }

    public function testEachCopyTakesTheFirstFreeSuffixAndIsNeverTheDefault(): void
    {
        $this->repository->store(new GraphTemplate(new GraphTemplateId(3), new GraphTemplateName('DEFAULT_GRAPH_1')));

        $result = ($this->handler)($this->command([1], 2));

        $copies = $result->copies->toArray();
        self::assertSame(['Default_Graph_2', 'Default_Graph_3'], array_map(static fn (GraphTemplate $copy): string => $copy->name->value, $copies));
        foreach ($copies as $copy) {
            self::assertFalse($copy->isDefault);
            self::assertSame(GraphTemplateBaseEnum::Binary, $copy->base);
            self::assertSame(1, $this->repository->copiedFrom[$copy->id()->value]);
        }
        self::assertTrue($this->repository->templates[1]->isDefault);
    }

    public function testItReportsTheUnknownTemplatesAndTheNamesTooLong(): void
    {
        $this->repository->store(new GraphTemplate(new GraphTemplateId(4), new GraphTemplateName(str_repeat('a', GraphTemplateName::MAX_LENGTH - 1))));

        $result = ($this->handler)($this->command([99, 4, 2, 99]));

        self::assertSame([99], $result->missingIds);
        self::assertSame([4], $result->nameTooLongIds);
        self::assertSame(['storage_1_1'], array_map(static fn (GraphTemplate $copy): string => $copy->name->value, $result->copies->toArray()));
    }

    public function testATemplateWhoseNameHoldsAForbiddenCharacterIsNotCopied(): void
    {
        // a name legacy stored HTML-encoded, read decoded
        $this->repository->store(new GraphTemplate(new GraphTemplateId(5), new GraphTemplateName('a <b>')));

        $result = ($this->handler)($this->command([5, 2]));

        self::assertSame([5], $result->forbiddenCharacterIds);
        self::assertSame(['storage_1_1'], array_map(static fn (GraphTemplate $copy): string => $copy->name->value, $result->copies->toArray()));
    }

    /**
     * @param list<int> $ids
     */
    private function command(array $ids, int $copies = 1): DuplicateGraphTemplatesCommand
    {
        return new DuplicateGraphTemplatesCommand(
            new Collection(array_map(static fn (int $id): GraphTemplateId => new GraphTemplateId($id), $ids), GraphTemplateId::class),
            $copies,
        );
    }
}
