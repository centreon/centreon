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

namespace App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use App\Reporting\Domain\Exception\InvalidReportingPeriodException;
use App\Reporting\Domain\Model\Period\PeriodPresetEnum;
use App\Reporting\Domain\Model\Period\ReportingPeriod;
use App\Reporting\Domain\Repository\ReportingTimeSettingsRepository;
use App\Security\Infrastructure\Security\CredentialUser;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Webmozart\Assert\Assert;

/**
 * Reads the reporting period of a request: `period`, a predefined one, or `start` and `end`, the first and last
 * days, `YYYY-MM-DD`; yesterday when none is given, as on the legacy pages. The days are those of the time zone
 * the platform runs in, the one the reporting cron cuts the archive into days.
 */
final readonly class ReportingRequestResolver
{
    public const PERIOD = 'period';
    public const START = 'start';
    public const END = 'end';

    public function __construct(
        private Security $security,
        private ClockInterface $clock,
        private ReportingTimeSettingsRepository $settingsRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $context the operation context, whose filters hold the query parameters
     *
     * @throws BadRequestHttpException
     */
    public function resolve(array $context): ReportingRequest
    {
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        $period = $this->period($filters);
        $settings = $this->settingsRepository->get();

        return new ReportingRequest(
            $user->credential->actingUser(),
            $period,
            $settings->durationOf($period),
            $settings->archiveWindowOf($period),
        );
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @throws BadRequestHttpException
     */
    private function period(array $filters): ReportingPeriod
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $preset = $filters[self::PERIOD] ?? null;
        $start = $filters[self::START] ?? null;
        $end = $filters[self::END] ?? null;

        if ($preset !== null && ($start !== null || $end !== null)) {
            throw new BadRequestHttpException('Ask for a "period" or for "start" and "end" days, not both.');
        }

        if ($start === null && $end === null) {
            if ($preset === null) {
                return ReportingPeriod::fromPreset(PeriodPresetEnum::Yesterday, $now);
            }

            $presetValue = is_string($preset) ? PeriodPresetEnum::tryFrom($preset) : null;
            if ($presetValue === null) {
                throw new BadRequestHttpException(sprintf(
                    'The "period" must be one of: %s.',
                    implode(', ', array_map(static fn (PeriodPresetEnum $case): string => $case->value, PeriodPresetEnum::cases())),
                ));
            }

            return ReportingPeriod::fromPreset($presetValue, $now);
        }

        try {
            return ReportingPeriod::fromDays($this->day($start, self::START, $now), $this->day($end, self::END, $now), $now);
        } catch (InvalidReportingPeriodException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }
    }

    /**
     * @throws BadRequestHttpException
     */
    private function day(mixed $value, string $name, \DateTimeImmutable $now): \DateTimeImmutable
    {
        if ($value === null) {
            throw new BadRequestHttpException('Ask for both "start" and "end" days.');
        }

        $day = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $now->getTimezone()) : false;
        if ($day === false || $day->format('Y-m-d') !== $value) {
            throw new BadRequestHttpException(sprintf('The "%s" day must be a date, YYYY-MM-DD.', $name));
        }

        return $day;
    }
}
