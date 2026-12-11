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

namespace Tests\App\Performance\Infrastructure\ApiPlatform\State\SavedGraph;

use Tests\App\Performance\Infrastructure\ApiPlatform\PerformanceApiTestCase;
use Webmozart\Assert\Assert;

/**
 * Deleting a graph through the HTTP API: only its owner can, not even an admin.
 */
final class DeleteSavedGraphProcessorTest extends PerformanceApiTestCase
{
    public function testTheOwnerDeletesTheirGraph(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->saveGraph(['name' => 'Mine', 'metric_ids' => [$this->metricIds['a-ping-rta']]])['id'] ?? null;
        Assert::integer($id);

        $this->request('DELETE', self::SAVED_GRAPHS . "/{$id}");
        self::assertResponseStatusCodeSame(204);
        $this->request('GET', self::SAVED_GRAPHS . "/{$id}");
        self::assertResponseStatusCodeSame(404);
    }

    public function testNobodyElseDeletesIt(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->saveGraph(['name' => 'Mine', 'metric_ids' => [$this->metricIds['a-ping-rta']]])['id'] ?? null;
        Assert::integer($id);

        // an admin is no exception: saved graphs are private
        $this->login();
        $this->request('DELETE', self::SAVED_GRAPHS . "/{$id}");
        self::assertResponseStatusCodeSame(404);

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM performance_saved_graph WHERE id = ?', [$id]));
    }

    public function testDeletingAGraphThatDoesNotExistAnswersNotFound(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $this->request('DELETE', self::SAVED_GRAPHS . '/2147483647');
        self::assertResponseStatusCodeSame(404);
        $this->request('DELETE', self::SAVED_GRAPHS . '/0');
        self::assertResponseStatusCodeSame(404);
    }
}
