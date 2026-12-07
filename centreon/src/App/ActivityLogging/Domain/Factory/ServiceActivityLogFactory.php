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

namespace App\ActivityLogging\Domain\Factory;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\ContactGroup\ContactGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceDataProcessing;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceExtendedInformations;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceMacro;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceNotificationOptionEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceNotifications;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceSchedulingOptions;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceStalkingOptionEnum;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceCategory\ServiceCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\Trap\TrapId;
use App\MonitoringConfiguration\Domain\Event\ServiceMassChanged;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Aggregate\TriStateEnum;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * @implements ActivityLogFactoryInterface<Service>
 */
#[AsTaggedItem(index: Service::class)]
final readonly class ServiceActivityLogFactory implements ActivityLogFactoryInterface
{
    public function create(ActionEnum $action, AggregateRoot $aggregate, Actor $firedBy, \DateTimeImmutable $firedAt): ActivityLog
    {
        $target = new Target(
            id: new TargetId($aggregate->id()->value),
            name: new TargetName($aggregate->name->value),
            type: TargetTypeEnum::Service,
        );

        $details = match ($action) {
            ActionEnum::Add, ActionEnum::Update, ActionEnum::MassChange => $this->details($aggregate),
            ActionEnum::Delete, ActionEnum::Enable, ActionEnum::Disable => [
                'service_name' => $aggregate->name->value,
                'host_id' => (string) $aggregate->hostId->value,
            ],
        };

        return new ActivityLog(
            id: null,
            action: $action,
            actor: $firedBy,
            target: $target,
            performedAt: $firedAt,
            details: $details,
        );
    }

    public function createForMassChange(ServiceMassChanged $event, Actor $firedBy): ActivityLog
    {
        return new ActivityLog(
            id: null,
            action: ActionEnum::MassChange,
            actor: $firedBy,
            target: new Target(
                id: new TargetId($event->serviceId->value),
                name: new TargetName($event->name->value),
                type: TargetTypeEnum::Service,
            ),
            performedAt: $event->firedAt,
            details: $this->details($event),
        );
    }

    /**
     * The form and the host, by legacy column and in legacy storage format, like {@see HostActivityLogFactory}.
     * The formats copy the Infrastructure write side's: change both together. The relations and the macros are
     * logged under the keys of the legacy service form.
     *
     * @return array<string, string>
     */
    private function details(Service|ServiceMassChanged $service): array
    {
        return [
            'service_description' => $service->name->value,
            'service_activate' => $service->activated ? '1' : '0',
            'service_template_model_stm_id' => (string) $service->templateId?->value,
            'command_command_id' => (string) $service->checkOptions->checkCommandId?->value,
            'command_command_id_arg' => $this->arguments($service->checkOptions->args),
            ...$this->schedulingDetails($service->schedulingOptions),
            ...$this->notificationDetails($service->notifications),
            ...$this->dataProcessingDetails($service->dataProcessing),
            ...$this->extendedInformationDetails($service->extendedInformations),
            'graph_id' => (string) $service->graphTemplateId?->value,
            'geo_coords' => (string) $service->extendedInformations?->geoCoordinates,
            'service_comment' => $service->extendedInformations->comment ?? '',
            'host_id' => (string) $service->hostId->value,
            ...$this->relationDetails($service),
            ...$this->macroDetails($service->checkOptions->macros),
        ];
    }

    /**
     * Comma-joined ids, under the keys of the legacy service form, sorted: the relations are sets, so the same
     * relations read back in another order do not show up as a change in Administration > Logs. The severity is
     * the levelled category the form names `criticality_id`.
     *
     * @return array<string, string>
     */
    private function relationDetails(Service|ServiceMassChanged $service): array
    {
        return [
            'criticality_id' => (string) $service->severityId?->value,
            'service_sgs' => $this->joinIds($service->serviceGroupIds->toArray()),
            'service_categories' => $this->joinIds($service->categoryIds->toArray()),
            'service_traps' => $this->joinIds($service->trapIds->toArray()),
        ];
    }

    /**
     * @param array<ServiceGroupId|ServiceCategoryId|TrapId> $ids
     */
    private function joinIds(array $ids): string
    {
        $values = array_map(static fn (ServiceGroupId|ServiceCategoryId|TrapId $id): int => $id->value, $ids);
        sort($values);

        return implode(',', $values);
    }

    /**
     * The macros in the format of the legacy service form (CentreonLogAction::prepareChanges()), which
     * Administration > Logs knows how to render, like {@see HostActivityLogFactory}: the names and the values
     * comma-joined, and the 0-based positions of the password macros in `refMacroPassword`, so that their values
     * are shown masked. A password value is hashed rather than logged, like legacy does: a change of a password
     * stored in the database shows up as another digest, without the password itself. A vaulted password keeps
     * the same `secret::` reference, so a new secret shows no difference: the secret is deliberately not
     * fingerprinted, to keep no trace of it outside the vault. `refMacroPassword` is left out when there is no
     * password macro, like legacy does: an empty value would be read as a position.
     *
     * Sorted by name, then value: a service's macros are a set, so the same macros read back in another order
     * are not a change.
     *
     * @param list<ServiceMacro> $macros
     *
     * @return array<string, string>
     */
    private function macroDetails(array $macros): array
    {
        usort(
            $macros,
            static fn (ServiceMacro $left, ServiceMacro $right): int => [$left->name->value, $left->value]
                <=> [$right->name->value, $right->value],
        );

        $passwordPositions = array_keys(array_filter($macros, static fn (ServiceMacro $macro): bool => $macro->isPassword));

        $details = [
            'macroInput' => implode(',', array_map(static fn (ServiceMacro $macro): string => $macro->name->value, $macros)),
            'macroValue' => implode(',', array_map(
                static fn (ServiceMacro $macro): string => $macro->isPassword ? md5($macro->value) : $macro->value,
                $macros,
            )),
        ];

        if ($passwordPositions !== []) {
            $details['refMacroPassword'] = implode(',', $passwordPositions);
        }

        return $details;
    }

    /**
     * @return array<string, string>
     */
    private function schedulingDetails(ServiceSchedulingOptions $options): array
    {
        return [
            'timeperiod_tp_id' => (string) $options->checkTimeperiodId?->value,
            'service_max_check_attempts' => (string) $options->maxCheckAttempts,
            'service_normal_check_interval' => (string) $options->normalCheckInterval,
            'service_retry_check_interval' => (string) $options->retryCheckInterval,
            'service_active_checks_enabled' => $this->triState($options->activeCheckEnabled),
            'service_passive_checks_enabled' => $this->triState($options->passiveCheckEnabled),
            'service_is_volatile' => $this->triState($options->isVolatile),
        ];
    }

    /**
     * No key without a notifications block (Cloud), as for hosts.
     *
     * @return array<string, string>
     */
    private function notificationDetails(?ServiceNotifications $notifications): array
    {
        if (! $notifications instanceof ServiceNotifications) {
            return [];
        }

        return [
            'service_notifications_enabled' => $this->triState($notifications->enabled),
            'service_use_only_contacts_from_host' => $notifications->useOnlyContactsFromHost ? '1' : '0',
            'contact_additive_inheritance' => $notifications->contactAdditiveInheritance ? '1' : '0',
            'cg_additive_inheritance' => $notifications->contactGroupAdditiveInheritance ? '1' : '0',
            'service_cs' => implode(',', array_map(
                static fn (NotificationContactId $id): int => $id->value,
                $notifications->contactIds->toArray(),
            )),
            'service_cgs' => implode(',', array_map(
                static fn (ContactGroupId $id): int => $id->value,
                $notifications->contactGroupIds->toArray(),
            )),
            'service_notification_interval' => (string) $notifications->interval,
            'timeperiod_tp_id2' => (string) $notifications->periodId?->value,
            'service_notification_options' => implode(',', array_map(
                static fn (ServiceNotificationOptionEnum $option): string => match ($option) {
                    ServiceNotificationOptionEnum::Warning => 'w',
                    ServiceNotificationOptionEnum::Unknown => 'u',
                    ServiceNotificationOptionEnum::Critical => 'c',
                    ServiceNotificationOptionEnum::Recovery => 'r',
                    ServiceNotificationOptionEnum::Flapping => 'f',
                    ServiceNotificationOptionEnum::DowntimeScheduled => 's',
                    ServiceNotificationOptionEnum::None => 'n',
                },
                $notifications->options,
            )),
            'service_first_notification_delay' => (string) $notifications->firstDelay,
            'service_recovery_notification_delay' => (string) $notifications->recoveryDelay,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function dataProcessingDetails(ServiceDataProcessing $dataProcessing): array
    {
        return [
            'service_obsess_over_service' => $this->triState($dataProcessing->obsessOverService),
            'service_acknowledgement_timeout' => (string) $dataProcessing->acknowledgmentTimeout,
            'service_check_freshness' => $this->triState($dataProcessing->checkFreshness),
            'service_freshness_threshold' => (string) $dataProcessing->freshnessThreshold,
            'service_flap_detection_enabled' => $this->triState($dataProcessing->flapDetectionEnabled),
            'service_low_flap_threshold' => (string) $dataProcessing->lowFlapThreshold,
            'service_high_flap_threshold' => (string) $dataProcessing->highFlapThreshold,
            'service_retain_status_information' => $this->triState($dataProcessing->retainStatusInformation),
            'service_retain_nonstatus_information' => $this->triState($dataProcessing->retainNonStatusInformation),
            'service_stalking_options' => implode(',', array_map(
                static fn (ServiceStalkingOptionEnum $option): string => match ($option) {
                    ServiceStalkingOptionEnum::Ok => 'o',
                    ServiceStalkingOptionEnum::Warning => 'w',
                    ServiceStalkingOptionEnum::Unknown => 'u',
                    ServiceStalkingOptionEnum::Critical => 'c',
                },
                $dataProcessing->stalkingOptions,
            )),
            'service_event_handler_enabled' => $this->triState($dataProcessing->eventHandlerEnabled),
            'command_command_id2' => (string) $dataProcessing->eventHandlerCommandId?->value,
            'command_command_id_arg2' => $this->arguments($dataProcessing->eventHandlerArgs),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function extendedInformationDetails(?ServiceExtendedInformations $informations): array
    {
        return [
            'esi_notes_url' => $informations->noteUrl ?? '',
            'esi_notes' => $informations->note ?? '',
            'esi_action_url' => $informations->actionUrl ?? '',
            'esi_icon_image' => (string) $informations?->iconId?->value,
            'esi_icon_image_alt' => $informations->altIcon ?? '',
        ];
    }

    private function triState(TriStateEnum $value): string
    {
        return match ($value) {
            TriStateEnum::False => '0',
            TriStateEnum::True => '1',
            TriStateEnum::UseDefault => '2',
        };
    }

    /**
     * As legacy stores them.
     *
     * @param list<string> $arguments
     */
    private function arguments(array $arguments): string
    {
        if ($arguments === []) {
            return '';
        }

        return '!' . implode('!', str_replace(["\n", "\t", "\r"], ['#BR#', '#T#', '#R#'], $arguments));
    }
}
