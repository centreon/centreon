import {
  Group,
  InputProps,
  InputPropsWithoutGroup,
  InputType
} from '@centreon/ui';

import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { useTranslation } from 'react-i18next';

import { formStateAtom } from '../../ConfigurationBase/atoms';
import {
  getBlock,
  stackedColumns,
  twoColumnsFromNarrow
} from '../../ResourceForm/grid';
import { AiProviderType } from '../models';
import {
  labelApiToken,
  labelAwsRegion,
  labelConnection,
  labelDefaultModel,
  labelDescription,
  labelEnabled,
  labelEndpointUrl,
  labelFastModel,
  labelGeneralInformation,
  labelModels,
  labelName,
  labelType
} from '../translatedLabels';
import ApiTokenField from './ApiTokenField';
import FetchModelsButton from './FetchModelsButton';
import ModelField from './ModelField';
import RegionField from './RegionField';
import TestConnectionButton from './TestConnectionButton';
import TypeField from './TypeField';

export const idPrefix = 'ai-provider-form';

// The name takes most of the row, the switch the rest.
const nameAndStatusColumns = 'grid-cols-[2fr_1fr] gap-x-8';

interface Props {
  canEdit: boolean;
}

interface FormInputsState {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

// Each section is one block whose fields are listed in display order: the
// Form sorts required inputs first within a group, a single block leaves it
// nothing to reorder.
export const useFormInputs = ({ canEdit }: Props): FormInputsState => {
  const { t } = useTranslation();
  const { mode } = useAtomValue(formStateAtom);
  // the panel header shows the switch to those who can edit a saved provider
  const isSwitchInHeader = equals(mode, 'edit') && canEdit;

  const getDisabled = (): boolean => !canEdit;
  // these actions call the provider with the configuration being edited: the
  // API requires the right to update it
  const hideWithoutWriteAccess = (): boolean => !canEdit;

  const pair = (
    name: string,
    columns: Array<InputPropsWithoutGroup>
  ): InputPropsWithoutGroup =>
    getBlock({ className: twoColumnsFromNarrow, columns, idPrefix, name });

  const section = (
    group: string,
    name: string,
    columns: Array<InputPropsWithoutGroup>
  ): InputProps => ({
    ...getBlock({ className: stackedColumns, columns, idPrefix, name }),
    group: t(group)
  });

  return {
    groups: [
      { isDividerHidden: true, name: t(labelGeneralInformation), order: 1 },
      { isDividerHidden: true, name: t(labelConnection), order: 2 },
      { isDividerHidden: true, name: t(labelModels), order: 3 }
    ],
    inputs: [
      section(labelGeneralInformation, 'general', [
        getBlock({
          className: isSwitchInHeader ? stackedColumns : nameAndStatusColumns,
          columns: [
            {
              dataTestId: `${idPrefix}-name`,
              fieldName: 'name',
              getDisabled,
              label: t(labelName),
              required: canEdit,
              type: InputType.Text
            },
            {
              dataTestId: `${idPrefix}-is-activated`,
              fieldName: 'isActivated',
              getDisabled,
              hideInput: () => isSwitchInHeader,
              // at most one provider is enabled: enabling this one disables
              // the other
              label: t(labelEnabled),
              type: InputType.Switch
            }
          ],
          idPrefix,
          name: 'name-and-status'
        }),
        {
          // a dropdown rather than a radio row: it stays compact in the side
          // panel and scales as providers are added. TypeField keeps the
          // stored value a plain enum string and defaults the name and models
          // on change.
          custom: { Component: TypeField },
          fieldName: 'type',
          getDisabled,
          label: t(labelType),
          required: canEdit,
          type: InputType.Custom
        },
        {
          dataTestId: `${idPrefix}-description`,
          fieldName: 'description',
          getDisabled,
          label: t(labelDescription),
          text: { multilineRows: 2 },
          type: InputType.Text
        }
      ]),
      section(labelConnection, 'connection', [
        {
          dataTestId: `${idPrefix}-endpoint-url`,
          fieldName: 'endpointUrl',
          getDisabled,
          // Bedrock has its region field below; the endpoint of the other
          // types is enforced by the API
          hideInput: (values) =>
            !equals(values.type, AiProviderType.OpenAiCompatible),
          label: t(labelEndpointUrl),
          required: canEdit,
          type: InputType.Text
        },
        {
          // Bedrock exposes only its AWS region; RegionField derives the
          // endpoint URL stored in the same endpointUrl field
          custom: { Component: RegionField },
          fieldName: 'endpointUrl',
          getDisabled,
          hideInput: (values) => !equals(values.type, AiProviderType.Bedrock),
          label: t(labelAwsRegion),
          required: canEdit,
          type: InputType.Custom
        },
        {
          // ApiTokenField masks the stored token in edit mode (see its note)
          custom: { Component: ApiTokenField },
          fieldName: 'apiToken',
          getDisabled,
          label: t(labelApiToken),
          required: canEdit,
          type: InputType.Custom
        },
        {
          custom: { Component: TestConnectionButton },
          fieldName: 'testConnection',
          hideInput: hideWithoutWriteAccess,
          // the grid keys its columns by label: each one is unique
          label: `${idPrefix}-testConnection`,
          type: InputType.Custom
        }
      ]),
      section(labelModels, 'models', [
        {
          // lists the provider's models into the fields below; uses the token
          // from the Connection section
          custom: { Component: FetchModelsButton },
          fieldName: 'fetchModels',
          hideInput: hideWithoutWriteAccess,
          label: `${idPrefix}-fetchModels`,
          type: InputType.Custom
        },
        // side by side from 600px, stacked in that order below
        pair('models-row', [
          {
            custom: { Component: ModelField },
            fieldName: 'defaultModel',
            getDisabled,
            label: t(labelDefaultModel),
            required: canEdit,
            type: InputType.Custom
          },
          {
            custom: { Component: ModelField },
            fieldName: 'fastModel',
            getDisabled,
            label: t(labelFastModel),
            type: InputType.Custom
          }
        ])
      ])
    ]
  };
};
