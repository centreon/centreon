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
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A certificate path without a leading slash is relative to /etc/pki/.
 */
final readonly class TelegrafConfigurationInput
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: 65535)]
        public ?int $confServerPort = null,

        #[CertificateFile]
        public ?string $confCertificate = null,

        #[CertificateFile(CertificateFile::PRIVATE_KEY_EXTENSIONS)]
        public ?string $confPrivateKey = null,

        #[CertificateFile]
        public ?string $otelPublicCertificate = null,

        #[CertificateFile]
        public ?string $otelCaCertificate = null,

        #[CertificateFile(CertificateFile::PRIVATE_KEY_EXTENSIONS)]
        public ?string $otelPrivateKey = null,
    ) {
    }
}
