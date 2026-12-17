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

namespace Core\Common\Infrastructure\RequestParameters\Normalizer;

use Centreon\Infrastructure\RequestParameters\Interfaces\NormalizerInterface;
use Centreon\Infrastructure\RequestParameters\RequestParametersTranslatorException;

/**
 * This normalizer translates a date (e.g. ISO 8601) into a timestamp, timestamps being kept as is.
 */
final class DateToTimestampNormalizer implements NormalizerInterface
{
    /**
     * @param mixed $valueToNormalize raw search value, possibly non-scalar
     *
     * @throws RequestParametersTranslatorException
     */
    public function normalize($valueToNormalize): ?int
    {
        if ($valueToNormalize === null || is_int($valueToNormalize)) {
            return $valueToNormalize;
        }
        if (! is_string($valueToNormalize)) {
            throw new RequestParametersTranslatorException(
                sprintf('Invalid date: %s given', get_debug_type($valueToNormalize))
            );
        }
        if (ctype_digit($valueToNormalize)) {
            return (int) $valueToNormalize;
        }

        // PHP reads an empty or blank string as the current time
        if (trim($valueToNormalize) === '') {
            throw new RequestParametersTranslatorException(sprintf('Invalid date "%s"', $valueToNormalize));
        }

        try {
            $date = new \DateTimeImmutable($valueToNormalize);
        } catch (\Exception $exception) {
            throw new RequestParametersTranslatorException(
                message: sprintf('Invalid date "%s"', $valueToNormalize),
                previous: $exception
            );
        }

        // PHP rolls a nonexistent date (e.g. February 30) forward with a parser warning
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && $errors['warning_count'] > 0) {
            throw new RequestParametersTranslatorException(sprintf('Invalid date "%s"', $valueToNormalize));
        }

        return $date->getTimestamp();
    }
}
