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
  menuAccessesBaseEndpoint
} from '../api/endpoints';
import type { FormValues } from '../models';
import {
  labelAccessiblePages,
  labelAlias,
  labelComments,
  labelGeneralInformation,
  labelName,
  labelRules
} from '../translatedLabels';
import PageRightsInput from './PageRights/PageRightsInput';

const idPrefix = 'menu-access-form';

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
          getText('alias', t(labelAlias))
        ],
        idPrefix,
        name: 'identity'
      }),
      {
        connectedAutocomplete: buildSelector({
          baseEndpoint: menuAccessesBaseEndpoint,
          chipColor: 'primary',
          endpoint: accessGroupsEndpoint,
          queryKey: `${idPrefix}-accessGroups`
        }),
        dataTestId: `${idPrefix}-accessGroups`,
        fieldName: 'accessGroups',
        label: t(labelRules),
        type: InputType.MultiConnectedAutocomplete
      },
      getText('comment', t(labelComments), { text: { multilineRows: 2 } })
    ],
    label: labelGeneralInformation,
    order: 1
  },
  {
    inputs: [
      {
        custom: { Component: PageRightsInput },
        fieldName: 'pages',
        label: t(labelAccessiblePages),
        type: InputType.Custom
      }
    ],
    label: labelAccessiblePages,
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
