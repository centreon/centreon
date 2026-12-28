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

namespace App\MonitoringConfiguration\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class CertificateFile extends Constraint
{
    public const CERTIFICATE_EXTENSIONS = ['cer', 'crt', 'cert'];
    public const PRIVATE_KEY_EXTENSIONS = ['key'];

    public string $message = 'This is not the path of a certificate the platform can read.';

    public string $extensionMessage = 'The file extension must be one of: {{ extensions }}.';

    /**
     * @param list<string> $extensions
     * @param bool $anyExtensionWithoutTls whether the extension is free when the agent configuration does not use TLS
     */
    public function __construct(
        public readonly array $extensions = self::CERTIFICATE_EXTENSIONS,
        public readonly bool $anyExtensionWithoutTls = false,
    ) {
        parent::__construct();
    }
}
