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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration;

use App\MonitoringConfiguration\Infrastructure\Validator\CertificateFile;
use App\MonitoringConfiguration\Infrastructure\Validator\ValidHostAddress;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AgentHostInput
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Positive]
        public ?int $id = null,

        #[Assert\Sequentially([new Assert\NotBlank(normalizer: 'trim'), new ValidHostAddress()])]
        public ?string $address = null,

        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: 65535)]
        public ?int $port = null,

        #[Assert\NotNull]
        #[Assert\Valid]
        public ?AgentTokenInput $token = null,

        #[CertificateFile]
        public ?string $pollerCaCertificate = null,

        #[Assert\Length(max: 255)]
        public ?string $pollerCaName = null,
    ) {
    }
}
