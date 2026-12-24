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

namespace App\Reporting\Infrastructure\Dbal;

use App\Reporting\Domain\Model\Period\ReportingTimeSettings;
use App\Reporting\Domain\Repository\ReportingTimeSettingsRepository;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The reporting settings are the platform's parameters without a contact, `report_*`, in `contact_param`.
 *
 * @phpstan-import-type ReportingParametersTypeAlias from ReportingTimeSettingsTransformer
 */
final readonly class DbalReportingTimeSettingsRepository extends DbalRepository implements ReportingTimeSettingsRepository
{
    /**
     * @param TransformerInterface<ReportingParametersTypeAlias, ReportingTimeSettings> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: ReportingTimeSettingsTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function get(): ReportingTimeSettings
    {
        $queryBuilder = $this->connection->createQueryBuilder();
        $queryBuilder
            ->select('cp.cp_key', 'cp.cp_value')
            ->from('contact_param', 'cp')
            ->where('cp.cp_contact_id IS NULL')
            ->andWhere($queryBuilder->expr()->in('cp.cp_key', ':keys'))
            ->setParameter('keys', ReportingTimeSettingsTransformer::KEYS, ArrayParameterType::STRING);

        /** @var array<string, string> $parameters */
        $parameters = $queryBuilder->executeQuery()->fetchAllKeyValue();

        return $this->transformer->transform($parameters);
    }
}
