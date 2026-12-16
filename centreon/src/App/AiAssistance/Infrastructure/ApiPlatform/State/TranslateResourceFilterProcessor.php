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

namespace App\AiAssistance\Infrastructure\ApiPlatform\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\AiAssistance\Application\Command\TranslateResourceFilterCommand;
use App\AiAssistance\Application\Command\TranslateResourceFilterResult;
use App\AiAssistance\Infrastructure\ApiPlatform\Resource\TranslateResourceFilterInput;
use App\AiAssistance\Infrastructure\ApiPlatform\Resource\TranslateResourceFilterResource;
use App\Shared\Application\Command\CommandBus;
use Psr\Log\LoggerInterface;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<TranslateResourceFilterInput, TranslateResourceFilterResource>
 */
final readonly class TranslateResourceFilterProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private LoggerInterface $logger,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): TranslateResourceFilterResource
    {
        $result = $this->commandBus->execute(
            new TranslateResourceFilterCommand(
                prompt: trim($data->prompt),
                currentFilter: $data->currentFilter,
            )
        );
        Assert::isInstanceOf($result, TranslateResourceFilterResult::class);
        if ($result->invalidOutputReason !== null) {
            // the prompt is not logged: it is free text typed by the user
            $this->logger->warning('Ask AI could not get a valid model output', [
                'reason' => $result->invalidOutputReason,
                'has_current_filter' => $data->currentFilter !== null && $data->currentFilter !== '',
            ]);
        }

        return new TranslateResourceFilterResource(
            intent: $result->intent,
            query: $result->query,
            scope: $result->scope,
        );
    }
}
