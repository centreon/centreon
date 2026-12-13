import { type Group, type InputProps, InputType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  namedChoicesDecoder,
  serviceChoicesDecoder
} from '../../shared/api/decoders';
import { connectedSelector } from '../../shared/Form/connectedSelector';
import {
  labelComment,
  labelHosts,
  labelServices
} from '../../shared/translatedLabels';
import {
  downtimeHostGroupsEndpoint,
  downtimeHostsEndpoint,
  downtimePollersEndpoint,
  downtimeServiceGroupsEndpoint,
  downtimeServicesEndpoint
} from '../api/endpoints';
import { usePermissions } from '../hooks/usePermissions';
import type { DowntimeFormValues } from '../models';
import {
  labelDuration,
  labelEnd,
  labelFixed,
  labelFlexible,
  labelHostGroups,
  labelMaintenanceWindow,
  labelPollers,
  labelResources,
  labelResourcesHelp,
  labelServiceGroups,
  labelStart,
  labelType,
  labelWithServices
} from '../translatedLabels';
import { hasHostTargets } from '../utils';
import DateTimeField from './DateTimeField';
import DurationField from './DurationField';
import KindHelp from './KindHelp';
import ResourcesHelp from './ResourcesHelp';

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

interface Target {
  endpoint: string;
  fieldName: keyof DowntimeFormValues;
  isAllowed: boolean;
  label: string;
  decoder: unknown;
}

// The form keys each input by its label: the help text below the kind has no
// label of its own, so it gets this key instead.
const kindHelpKey = 'kind-help';

export const useFormInputs = (): FormInputs => {
  const { t } = useTranslation();
  const { canScheduleHosts, canScheduleServices } = usePermissions();

  const resources = t(labelResources);
  const windowGroup = t(labelMaintenanceWindow);
  // Its title only for assistive technologies: the field says what it is.
  const why = t(labelComment);

  // A user allowed to schedule downtimes on hosts only, or on services only,
  // is not offered the other kind.
  const targets: Array<Target> = [
    {
      decoder: namedChoicesDecoder,
      endpoint: downtimeHostsEndpoint,
      fieldName: 'hosts',
      isAllowed: canScheduleHosts,
      label: labelHosts
    },
    {
      decoder: serviceChoicesDecoder,
      endpoint: downtimeServicesEndpoint,
      fieldName: 'services',
      isAllowed: canScheduleServices,
      label: labelServices
    },
    {
      decoder: namedChoicesDecoder,
      endpoint: downtimeHostGroupsEndpoint,
      fieldName: 'hostGroups',
      isAllowed: canScheduleHosts,
      label: labelHostGroups
    },
    {
      decoder: namedChoicesDecoder,
      endpoint: downtimeServiceGroupsEndpoint,
      fieldName: 'serviceGroups',
      isAllowed: canScheduleServices,
      label: labelServiceGroups
    },
    {
      decoder: namedChoicesDecoder,
      endpoint: downtimePollersEndpoint,
      fieldName: 'pollers',
      isAllowed: canScheduleHosts,
      label: labelPollers
    }
  ];

  const targetInputs = targets
    .filter(({ isAllowed }) => isAllowed)
    .map(
      ({ decoder, endpoint, fieldName, label }) =>
        ({
          connectedAutocomplete: connectedSelector(
            endpoint,
            decoder,
            `downtime-form-${fieldName}`
          ),
          dataTestId: label,
          fieldName,
          label: t(label),
          type: InputType.MultiConnectedAutocomplete
        }) as Omit<InputProps, 'group'>
    );

  return {
    groups: [
      { name: resources, order: 1 },
      { isDividerHidden: true, name: windowGroup, order: 2 },
      {
        isDividerHidden: true,
        name: why,
        order: 3,
        titleAttributes: { className: 'sr-only' }
      }
    ],
    inputs: [
      {
        custom: { Component: ResourcesHelp },
        fieldName: 'resourcesHelp',
        group: resources,
        label: labelResourcesHelp,
        type: InputType.Custom
      },
      {
        fieldName: 'targets',
        grid: {
          columns: targetInputs,
          gridTemplateColumns: 'repeat(2, minmax(0, 1fr))'
        },
        group: resources,
        label: labelResources,
        type: InputType.Grid
      },
      {
        dataTestId: labelWithServices,
        fieldName: 'withServices',
        group: resources,
        // The services of the hosts picked: only with hosts among the
        // targets, and the right to schedule downtimes on services.
        hideInput: (values) =>
          !canScheduleServices || !hasHostTargets(values as DowntimeFormValues),
        label: t(labelWithServices),
        type: InputType.Checkbox
      },
      {
        fieldName: 'dates',
        grid: {
          columns: [
            {
              custom: { Component: DateTimeField },
              dataTestId: labelStart,
              fieldName: 'startTime',
              label: labelStart,
              required: true,
              type: InputType.Custom
            },
            {
              custom: { Component: DateTimeField },
              dataTestId: labelEnd,
              fieldName: 'endTime',
              label: labelEnd,
              required: true,
              type: InputType.Custom
            }
          ],
          gridTemplateColumns: 'repeat(2, minmax(0, 1fr))'
        },
        group: windowGroup,
        label: labelMaintenanceWindow,
        type: InputType.Grid
      },
      {
        dataTestId: labelType,
        fieldName: 'kind',
        group: windowGroup,
        label: t(labelType),
        segmentedButtons: {
          options: [
            { label: t(labelFixed), value: 'fixed' },
            { label: t(labelFlexible), value: 'flexible' }
          ]
        },
        type: InputType.SegmentedButtons
      },
      {
        custom: { Component: KindHelp },
        fieldName: 'kindHelp',
        group: windowGroup,
        label: kindHelpKey,
        type: InputType.Custom
      },
      {
        custom: { Component: DurationField },
        fieldName: 'duration',
        group: windowGroup,
        hideInput: (values) => values.kind !== 'flexible',
        label: labelDuration,
        type: InputType.Custom
      },
      {
        dataTestId: labelComment,
        fieldName: 'comment',
        group: why,
        label: t(labelComment),
        required: true,
        text: { multilineRows: 3 },
        type: InputType.Text
      }
    ]
  };
};
