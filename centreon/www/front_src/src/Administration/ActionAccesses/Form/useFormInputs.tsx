import { type InputPropsWithoutGroup, InputType } from '@centreon/ui';

import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type FormInputs,
  getFormInputs
} from '../../../Configuration/ResourceForm/formInputs';
import {
  getBlock,
  twoColumnsFromNarrow
} from '../../../Configuration/ResourceForm/grid';
import { buildSelector } from '../../../Configuration/ResourceForm/selector';
import {
  accessGroupsEndpoint,
  actionAccessesBaseEndpoint
} from '../api/endpoints';
import type { FormValues } from '../models';
import {
  labelAllowedActions,
  labelDescription,
  labelGeneralInformation,
  labelName,
  labelRules
} from '../translatedLabels';
import ActionsInput from './Actions/ActionsInput';

const idPrefix = 'action-access-form';

const getText = (
  fieldName: keyof FormValues,
  label: string,
  props: Partial<InputPropsWithoutGroup> = {}
): InputPropsWithoutGroup => ({
  dataTestId: `${idPrefix}-${fieldName}`,
  fieldName,
  label,
  type: InputType.Text,
  ...props
});

const getSections = (t: TFunction) => [
  {
    inputs: [
      getBlock({
        className: twoColumnsFromNarrow,
        columns: [
          getText('name', t(labelName), { required: true }),
          getText('description', t(labelDescription))
        ],
        idPrefix,
        name: 'identity'
      }),
      {
        connectedAutocomplete: buildSelector({
          baseEndpoint: actionAccessesBaseEndpoint,
          chipColor: 'primary',
          endpoint: accessGroupsEndpoint,
          queryKey: `${idPrefix}-accessGroups`
        }),
        dataTestId: `${idPrefix}-accessGroups`,
        fieldName: 'accessGroups',
        label: t(labelRules),
        type: InputType.MultiConnectedAutocomplete
      }
    ],
    label: labelGeneralInformation,
    order: 1
  },
  {
    inputs: [
      {
        custom: { Component: ActionsInput },
        fieldName: 'actions',
        label: t(labelAllowedActions),
        type: InputType.Custom
      }
    ],
    label: labelAllowedActions,
    order: 2
  }
];

export const useFormInputs = ({
  canEdit
}: {
  canEdit: boolean;
}): FormInputs => {
  const { t } = useTranslation();

  return useMemo(
    () => getFormInputs({ canEdit, placedSections: getSections(t), t }),
    [canEdit, t]
  );
};
