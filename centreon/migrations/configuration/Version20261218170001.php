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

namespace Centreon\Migrations\Configuration;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\Upgrade\Infrastructure\Migration\DmlMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261218170001 extends DmlMigration
{
    /** Table => primary key. */
    private const array TABLES = [
        'host' => 'host_id',
        'service' => 'service_id',
        'hostgroup' => 'hg_id',
        'servicegroup' => 'sg_id',
        'meta_service' => 'meta_id',
    ];

    public function getDescription(): string
    {
        return 'Rewrite the geographic coordinates to their stored form, and clear the invalid ones';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table => $idColumn) {
            $cleared = [];
            /** @var array<int|string, string> $storedCoords */
            $storedCoords = $this->connection->fetchAllKeyValue(sprintf('SELECT `%s`, `geo_coords` FROM `%s` WHERE `geo_coords` IS NOT NULL', $idColumn, $table));
            foreach ($storedCoords as $id => $coords) {
                $normalized = $this->normalize($coords);
                if ($normalized === $coords) {
                    continue;
                }

                $this->addSql(sprintf('UPDATE `%s` SET `geo_coords` = ? WHERE `%s` = ?', $table, $idColumn), [$normalized, (int) $id]);
                if ($normalized === null && trim($coords) !== '') {
                    $cleared[] = $id;
                }
            }

            $this->warnIf($cleared !== [], sprintf('Cleared %d invalid geographic coordinates of the %s table (%s: [%s])', count($cleared), $table, $idColumn, implode(', ', $cleared)));
        }
    }

    public function revert(Schema $schema): void
    {
        $this->write('The normalized geographic coordinates stay: their previous values are not kept');
    }

    private function normalize(string $coords): ?string
    {
        if (trim($coords) === '') {
            return null;
        }

        try {
            return (string) GeoCoordinates::fromString($coords);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
