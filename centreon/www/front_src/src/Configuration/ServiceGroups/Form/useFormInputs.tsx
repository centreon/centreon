import { type Group, type InputProps, InputType } from '@centreon/ui';
import { platformFeaturesAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { formStateAtom } from '../../ConfigurationBase/atoms';
import {
  labelAlias,
  labelEnabled,
  labelName
} from '../../ConfigurationBase/translatedLabels';
import { twoColumnsFromNarrow } from '../../ResourceForm/grid';
import { buildSelector } from '../../ResourceForm/selector';
import {
  resourceAccessRulesEndpoint,
  serviceGroupServicesEndpoint,
  serviceGroupServiceTemplatesEndpoint,
  serviceGroupsBaseEndpoint,
  servicesSelectorDecoder,
  serviceTemplatePairsSelectorDecoder
} from '../api';
import {
  labelAdditionalInformation,
  labelApplyResourceAccessRules,
  labelComments,
  labelGeneralInformation,
  labelGeographicCoordinates,
  labelLinkedHostServices,
  labelLinkedServiceTemplates,
  labelRelations,
  labelResourceAccessRules
} from '../translatedLabels';

// Fixed, for Pendo.
export const getTestId = (field: string): string =>
  `service-group-form-${field}`;

interface FormInputsState {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

const useFormInputs = ({ canEdit }: { canEdit: boolean }): FormInputsState => {
  const { t } = useTranslation();

  const isCloudPlatform = !!useAtomValue(platformFeaturesAtom)?.isCloudPlatform;
  const { mode } = useAtomValue(formStateAtom);

  // An opened group is enabled or disabled from the panel header; the field
  // stays for a new group, and to show the status to a read-only user, who
  // has no such switch.
  const isStatusShown = equals(mode, 'add') || !canEdit;

  return useMemo(() => {
    const getDisabled = (): boolean => !canEdit;

    const groups: Array<Group> = [
      { isDividerHidden: true, name: t(labelGeneralInformation), order: 1 },
      { isDividerHidden: true, name: t(labelRelations), order: 2 },
      ...(isCloudPlatform
        ? [
            {
              isDividerHidden: true,
              name: t(labelResourceAccessRules),
              order: 3
            }
          ]
        : []),
      { name: t(labelAdditionalInformation), order: 4 }
    ];

    const inputs: Array<InputProps> = [
      {
        // Keys the grid among its siblings: renders nothing.
        fieldName: 'general-information',
        grid: {
          className: twoColumnsFromNarrow,
          columns: [
            {
              dataTestId: getTestId('name'),
              fieldName: 'name',
              getDisabled,
              label: t(labelName),
              required: true,
              type: InputType.Text
            },
            {
              dataTestId: getTestId('alias'),
              fieldName: 'alias',
              getDisabled,
              label: t(labelAlias),
              required: true,
              type: InputType.Text
            }
          ]
        },
        group: t(labelGeneralInformation),
        label: getTestId('general-information'),
        type: InputType.Grid
      },
      ...(isStatusShown
        ? [
            {
              dataTestId: getTestId('status'),
              fieldName: 'isActivated',
              getDisabled,
              group: t(labelGeneralInformation),
              label: t(labelEnabled),
              type: InputType.Switch
            }
          ]
        : []),
      {
        connectedAutocomplete: buildSelector({
          baseEndpoint: serviceGroupsBaseEndpoint,
          chipColor: 'primary',
          decoder: servicesSelectorDecoder,
          endpoint: serviceGroupServicesEndpoint,
          queryKey: getTestId('services'),
          searchParameter: 'search'
        }),
        dataTestId: getTestId('services'),
        fieldName: 'services',
        getDisabled,
        group: t(labelRelations),
        label: t(labelLinkedHostServices),
        type: InputType.MultiConnectedAutocomplete
      },
      {
        connectedAutocomplete: buildSelector({
          baseEndpoint: serviceGroupsBaseEndpoint,
          chipColor: 'primary',
          decoder: serviceTemplatePairsSelectorDecoder,
          endpoint: serviceGroupServiceTemplatesEndpoint,
          queryKey: getTestId('service-templates'),
          searchParameter: 'search'
        }),
        dataTestId: getTestId('service-templates'),
        fieldName: 'serviceTemplates',
        getDisabled,
        group: t(labelRelations),
        label: t(labelLinkedServiceTemplates),
        type: InputType.MultiConnectedAutocomplete
      },
      ...(isCloudPlatform
        ? [
            {
              // The Core API, as on Host Groups.
              connectedAutocomplete: {
                additionalConditionParameters: [],
                chipColor: 'primary',
                customQueryParameters: [],
                endpoint: resourceAccessRulesEndpoint,
                filterKey: 'name',
                queryKey: getTestId('resource-access-rules')
              },
              dataTestId: getTestId('resource-access-rules'),
              fieldName: 'resourceAccessRules',
              getDisabled,
              group: t(labelResourceAccessRules),
              label: t(labelApplyResourceAccessRules),
              required: true,
              type: InputType.MultiConnectedAutocomplete
            }
          ]
        : []),
      {
        dataTestId: getTestId('geo-coords'),
        fieldName: 'geoCoords',
        getDisabled,
        group: t(labelAdditionalInformation),
        label: t(labelGeographicCoordinates),
        type: InputType.Text
      },
      {
        dataTestId: getTestId('comment'),
        fieldName: 'comment',
        getDisabled,
        group: t(labelAdditionalInformation),
        label: t(labelComments),
        text: { multilineRows: 3 },
        type: InputType.Text
      }
    ];

    return { groups, inputs };
  }, [t, canEdit, isCloudPlatform, isStatusShown]);
};

export default useFormInputs;
