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

namespace Tests\App\Upgrade\Infrastructure\ApiPlatform\Resource;

use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use App\Upgrade\Domain\Model\ModuleUpdateFailure;
use App\Upgrade\Infrastructure\ApiPlatform\State\UpdateProcessor;
use App\Upgrade\Infrastructure\Lock\SymfonyUpdateLocker;
use Symfony\Component\Lock\LockFactory;
use Tests\App\Shared\ApiTestCase;

final class UpdateResourceTest extends ApiTestCase
{
    public function testAnUpdateRequestedDuringAnotherOneIsAConflict(): void
    {
        /** @var LockFactory $lockFactory */
        $lockFactory = self::getContainer()->get(LockFactory::class);
        $lock = $lockFactory->createLock(SymfonyUpdateLocker::LOCK_NAME);
        self::assertTrue($lock->acquire());

        try {
            $this->login();
            $this->request('POST', '/api/latest/platform/updates');

            self::assertResponseStatusCodeSame(409);
            self::assertJsonContains(['message' => 'An update is already in progress']);
        } finally {
            $lock->release();
        }
    }

    public function testAnUpdateLeavingModulesOutdatedListsThem(): void
    {
        $this->updateLeaving([new ModuleUpdateFailure('centreon-fixture', 'Table "fx" already exists')]);
        $this->login();
        $this->request('POST', '/api/latest/platform/updates');

        self::assertResponseStatusCodeSame(200);
        self::assertJsonContains(['failed_modules' => [['module' => 'centreon-fixture', 'reason' => 'Table "fx" already exists']]]);
    }

    public function testACompleteUpdateAnswersNoContent(): void
    {
        $this->updateLeaving([]);
        $this->login();
        $this->request('POST', '/api/latest/platform/updates');

        self::assertResponseStatusCodeSame(204);
    }

    /**
     * @param list<ModuleUpdateFailure> $failures
     */
    private function updateLeaving(array $failures): void
    {
        self::getContainer()->set(UpdateProcessor::class, new UpdateProcessor(new readonly class (new Collection($failures, ModuleUpdateFailure::class)) implements CommandBus {
            /**
             * @param Collection<ModuleUpdateFailure> $failures
             */
            public function __construct(private Collection $failures)
            {
            }

            /**
             * @return Collection<ModuleUpdateFailure>
             */
            public function execute(object $command): Collection
            {
                return $this->failures;
            }
        }));
    }
}
