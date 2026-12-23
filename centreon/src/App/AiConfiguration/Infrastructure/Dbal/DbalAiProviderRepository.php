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

namespace App\AiConfiguration\Infrastructure\Dbal;

use App\AiConfiguration\Domain\Exception\AiProviderActivationConflictException;
use App\AiConfiguration\Domain\Exception\AiProviderAlreadyExistsException;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\Pricing;
use App\AiConfiguration\Domain\Model\AiProvider\SpendLimit;
use App\AiConfiguration\Domain\Model\AiProvider\TierPricing;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use App\AiConfiguration\Domain\Repository\Criteria\AiProviderCriteria;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Query\QueryBuilder;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * @phpstan-type RowTypeAlias = array{
 *   ap_id: int|string,
 *   ap_type: string,
 *   ap_name: string,
 *   ap_description: string|null,
 *   ap_is_activated: int|string,
 *   ap_configuration: string,
 * }
 */
final readonly class DbalAiProviderRepository extends DbalRepository implements AiProviderRepository
{
    use DbalCriteriaApplierTrait;
    public const TABLE_NAME = 'ai_provider_configuration';
    private const SINGLE_ACTIVATED_KEY = 'ai_provider_configuration_single_activated';

    /**
     * @param TransformerInterface<RowTypeAlias, AiProvider> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: AiProviderTransformer::class)]
        private TransformerInterface $transformer,

        private ClockInterface $clock,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getById(AiProviderId $id): AiProvider
    {
        return $this->fetchById($id, false);
    }

    /**
     * @inheritDoc
     */
    public function getByIdForUpdate(AiProviderId $id): AiProvider
    {
        return $this->fetchById($id, true);
    }

    public function findOneByName(AiProviderName $name): ?AiProvider
    {
        $qb = $this->connection->createQueryBuilder();

        $qb->select(...self::getSelectColumns())
            ->from(self::TABLE_NAME, 'ap')
            ->where('ap.name = :name')
            ->setParameter('name', $name->value)
            ->setMaxResults(1);

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row ? $this->transformer->transform($row) : null;
    }

    public function findActivated(): ?AiProvider
    {
        return $this->fetchActivated(false);
    }

    public function findActivatedForUpdate(): ?AiProvider
    {
        return $this->fetchActivated(true);
    }

    /**
     * @inheritDoc
     */
    public function findAll(?AiProviderCriteria $criteria = null): \IteratorAggregate&\Countable
    {
        $qb = $this->connection->createQueryBuilder();

        $qb->select(...self::getSelectColumns())
            ->from(self::TABLE_NAME, 'ap');

        if ($criteria instanceof AiProviderCriteria) {
            $this->filterByCriteria($qb, $criteria);
        }

        $pagination = $criteria?->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var array<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return new Collection(
                array_map(fn (array $row): AiProvider => $this->transformer->transform($row), $rows),
                AiProvider::class
            );
        }

        $count = $this->countOnQueryBuilder($qb); // must be done before fetching all rows

        $qb->setFirstResult($pagination->getOffset())
            ->setMaxResults($pagination->itemsPerPage);

        /** @var array<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: new Collection(
                array_map(fn (array $row): AiProvider => $this->transformer->transform($row), $rows),
                AiProvider::class
            ),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function countAll(): int
    {
        $count = $this->connection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from(self::TABLE_NAME, 'ap')
            ->executeQuery()
            ->fetchOne();

        Assert::integer($count);

        return $count;
    }

    /**
     * @inheritDoc
     */
    public function add(AiProvider $aiProvider): void
    {
        $now = $this->clock->now()->getTimestamp();

        $qb = $this->connection->createQueryBuilder();

        $qb->insert(self::TABLE_NAME)
            ->values([
                'type' => ':type',
                'name' => ':name',
                'description' => ':description',
                'is_activated' => ':is_activated',
                'configuration' => ':configuration',
                'created_at' => ':created_at',
                'updated_at' => ':updated_at',
            ])
            ->setParameter('type', $aiProvider->type()->value)
            ->setParameter('name', $aiProvider->name()->value)
            ->setParameter('description', $aiProvider->description()?->value)
            ->setParameter('is_activated', $aiProvider->isActivated() ? 1 : 0)
            ->setParameter('configuration', $this->encodeConfiguration($aiProvider))
            ->setParameter('created_at', $now)
            ->setParameter('updated_at', $now);

        try {
            $qb->executeStatement();
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->toDomainConflict($exception, $aiProvider);
        } catch (DbalException $exception) {
            // a deadlock or lock wait message quotes no value, and the bus drops it for a 409
            if ($exception instanceof RetryableException) {
                throw $exception;
            }

            // not chained: see AiProviderWriteFailedException
            throw AiProviderWriteFailedException::forCreation();
        }

        $this->setId($aiProvider, new AiProviderId((int) $this->connection->lastInsertId()));
    }

    /**
     * @inheritDoc
     */
    public function update(AiProvider ...$aiProviders): void
    {
        if ($aiProviders === []) {
            return;
        }

        // the unique key on the enabled provider is checked row by row: when
        // the enabled provider changes, the previous one is disabled first
        usort(
            $aiProviders,
            static fn (AiProvider $left, AiProvider $right): int => $left->isActivated() <=> $right->isActivated()
        );

        foreach ($aiProviders as $aiProvider) {
            $aiProviderId = $aiProvider->id();
            Assert::isInstanceOf($aiProviderId, AiProviderId::class);

            $qb = $this->connection->createQueryBuilder();

            $qb->update(self::TABLE_NAME)
                ->set('name', ':name')
                ->set('description', ':description')
                ->set('is_activated', ':is_activated')
                ->set('configuration', ':configuration')
                ->set('updated_at', ':updated_at')
                ->where('id = :id')
                ->setParameter('id', $aiProviderId->value)
                ->setParameter('name', $aiProvider->name()->value)
                ->setParameter('description', $aiProvider->description()?->value)
                ->setParameter('is_activated', $aiProvider->isActivated() ? 1 : 0)
                ->setParameter('configuration', $this->encodeConfiguration($aiProvider))
                ->setParameter('updated_at', $this->clock->now()->getTimestamp());

            try {
                $qb->executeStatement();
            } catch (UniqueConstraintViolationException $exception) {
                throw $this->toDomainConflict($exception, $aiProvider);
            } catch (DbalException $exception) {
                // a deadlock or lock wait message quotes no value, and the bus drops it for a 409
                if ($exception instanceof RetryableException) {
                    throw $exception;
                }

                // not chained: see AiProviderWriteFailedException
                throw AiProviderWriteFailedException::forUpdate($aiProviderId);
            }
        }
    }

    public function delete(AiProvider $aiProvider): void
    {
        $aiProviderId = $aiProvider->id();
        Assert::isInstanceOf($aiProviderId, AiProviderId::class);

        $qb = $this->connection->createQueryBuilder();

        $qb->delete(self::TABLE_NAME)
            ->where('id = :id')
            ->setParameter('id', $aiProviderId->value);

        $qb->executeStatement();
    }

    /**
     * @return array<string>
     */
    public static function getSelectColumns(string $alias = 'ap'): array
    {
        return [
            "{$alias}.id AS ap_id",
            "{$alias}.type AS ap_type",
            "{$alias}.name AS ap_name",
            "{$alias}.description AS ap_description",
            "{$alias}.is_activated AS ap_is_activated",
            "{$alias}.configuration AS ap_configuration",
        ];
    }

    private function fetchById(AiProviderId $id, bool $lock): AiProvider
    {
        $qb = $this->connection->createQueryBuilder();

        $qb->select(...self::getSelectColumns())
            ->from(self::TABLE_NAME, 'ap')
            ->where('ap.id = :id')
            ->setParameter('id', $id->value)
            ->setMaxResults(1);
        if ($lock) {
            $qb->forUpdate();
        }

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();
        if (! $row) {
            throw new AiProviderNotFoundException(['id' => $id->value], 'AI provider configuration not found');
        }

        return $this->transformer->transform($row);
    }

    private function fetchActivated(bool $lock): ?AiProvider
    {
        $qb = $this->connection->createQueryBuilder();

        $qb->select(...self::getSelectColumns())
            ->from(self::TABLE_NAME, 'ap')
            // the unique key on the marker: a locking read takes one index record, not a scan of the table
            ->where('ap.activated_marker = 1')
            ->setMaxResults(1);
        if ($lock) {
            $qb->forUpdate();
        }

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row ? $this->transformer->transform($row) : null;
    }

    private function filterByCriteria(QueryBuilder $qb, AiProviderCriteria $criteria): void
    {
        foreach ($criteria->getNames() as $operator => $names) {
            if ($operator === AiProviderCriteria::OPERATOR_LIKE) {
                $likeExpressions = [];
                foreach ($names as $index => $name) {
                    $parameter = "name_like_{$index}";
                    $likeExpressions[] = $qb->expr()->like('ap.name', ":{$parameter}");
                    $qb->setParameter($parameter, '%' . $name . '%');
                }
                $qb->andWhere($qb->expr()->or(...$likeExpressions));

                continue;
            }

            $qb->andWhere($qb->expr()->in('ap.name', ':names'))
                ->setParameter('names', $names, ArrayParameterType::STRING);
        }

        if (count($criteria->getTypes()) > 0) {
            $qb->andWhere($qb->expr()->in('ap.type', ':types'))
                ->setParameter(
                    'types',
                    array_map(static fn (AiProviderTypeEnum $type): string => $type->value, $criteria->getTypes()->toArray()),
                    ArrayParameterType::STRING
                );
        }

        if ($criteria->getIsActivated() !== null) {
            $qb->andWhere('ap.is_activated = :is_activated')
                ->setParameter('is_activated', $criteria->getIsActivated() ? 1 : 0);
        }

        $this->applySort($qb, 'ap', $criteria);
    }

    private function countOnQueryBuilder(QueryBuilder $qb): int
    {
        $qb = clone $qb; // avoid modifying the initial query builder

        $count = $qb
            ->select('COUNT(DISTINCT ap.id)')
            ->setFirstResult(0) // reset any pagination
            ->setMaxResults(null)
            ->executeQuery()
            ->fetchOne();

        Assert::integer($count);

        return $count;
    }

    /**
     * A concurrent request got there first: another provider enabled (the
     * generated `activated_marker` column holds a unique key), or the name
     * taken. Not chained: see AiProviderWriteFailedException.
     */
    private function toDomainConflict(
        UniqueConstraintViolationException $exception,
        AiProvider $aiProvider,
    ): AiProviderActivationConflictException|AiProviderAlreadyExistsException {
        if (str_contains($exception->getMessage(), self::SINGLE_ACTIVATED_KEY)) {
            return AiProviderActivationConflictException::anotherProviderEnabled();
        }

        return new AiProviderAlreadyExistsException(
            ['name' => $aiProvider->name()->value],
            sprintf("An AI provider configuration with name '%s' already exists.", $aiProvider->name()->value),
            409,
        );
    }

    private function encodeConfiguration(AiProvider $aiProvider): string
    {
        $pricing = $aiProvider->billing()->pricing;
        $limit = $aiProvider->billing()->limit;

        return json_encode([
            'endpoint_url' => $aiProvider->endpointUrl()->value,
            'api_token' => $aiProvider->apiToken()?->value,
            'default_model' => $aiProvider->defaultModel()->value,
            'fast_model' => $aiProvider->fastModel()?->value,
            'default_model_reasoning' => $aiProvider->defaultModelReasoning()->value,
            'fast_model_reasoning' => $aiProvider->fastModelReasoning()->value,
            'currency' => $aiProvider->billing()->currency?->value,
            'pricing' => $pricing instanceof Pricing ? [
                'default' => [
                    'input' => $pricing->default->inputPricePerMillion,
                    'output' => $pricing->default->outputPricePerMillion,
                ],
                'fast' => $pricing->fast instanceof TierPricing ? [
                    'input' => $pricing->fast->inputPricePerMillion,
                    'output' => $pricing->fast->outputPricePerMillion,
                ] : null,
            ] : null,
            'limits' => $limit instanceof SpendLimit ? [
                'daily' => $limit->daily,
                'monthly' => $limit->monthly,
            ] : null,
        ], \JSON_THROW_ON_ERROR);
    }
}
