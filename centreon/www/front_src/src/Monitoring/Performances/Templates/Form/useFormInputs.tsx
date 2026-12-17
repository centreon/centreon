import {
  type Group,
  type InputProps,
  type InputPropsWithoutGroup,
  InputType
} from '@centreon/ui';

import type { TFunction } from 'i18next';
import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { disableWithoutWriteAccess } from '../../../../Configuration/ResourceForm/formInputs';
import {
  getBlock,
  twoColumnsFromNarrow
} from '../../../../Configuration/ResourceForm/grid';
import DefaultSwitch from '../../shared/DefaultSwitch';
import Hint from '../../shared/Hint';
import {
  labelBase,
  labelBaseHelper,
  labelComment,
  labelDefaultTemplate,
  labelDefaultTemplateHelper,
  labelDefaultTemplateLocked,
  labelMinimumValue,
  labelMinimumValueHelper,
  labelName
} from '../translatedLabels';

const idPrefix = 'graph-template-form';

const DefaultTemplateSwitch = (props: InputPropsWithoutGroup): ReactElement => (
  <DefaultSwitch
    {...props}
    labelHelper={labelDefaultTemplateHelper}
    labelLocked={labelDefaultTemplateLocked}
  />
);

const getHint = ({
  label,
  name
}: {
  label: string;
  name: string;
}): InputPropsWithoutGroup => ({
  custom: { Component: Hint },
  fieldName: name,
  label,
  type: InputType.Custom
});

const getInputs = (t: TFunction): Array<InputPropsWithoutGroup> => [
  {
    dataTestId: `${idPrefix}-name`,
    fieldName: 'name',
    label: t(labelName),
    required: true,
    type: InputType.Text
  },
  getBlock({
    columns: [
      {
        // The radio hands its value over as text.
        change: ({ setFieldValue, value }) =>
          setFieldValue('base', Number(value)),
        dataTestId: `${idPrefix}-base`,
        fieldName: 'base',
        label: t(labelBase),
        radio: {
          options: [
            { label: '1000', value: '1000' },
            { label: '1024', value: '1024' }
          ],
          row: true
        },
        type: InputType.Radio
      },
      getHint({ label: t(labelBaseHelper), name: 'base-hint' })
    ],
    idPrefix,
    name: 'base'
  }),
  getBlock({
    className: twoColumnsFromNarrow,
    columns: [
      getBlock({
        columns: [
          {
            // Kept as typed: the number field would drop the decimals.
            change: ({ setFieldValue, value }) =>
              setFieldValue('minimumValue', value),
            dataTestId: `${idPrefix}-minimumValue`,
            fieldName: 'minimumValue',
            label: t(labelMinimumValue),
            text: { type: 'number' },
            type: InputType.Text
          },
          getHint({
            label: t(labelMinimumValueHelper),
            name: 'minimum-value-hint'
          })
        ],
        idPrefix,
        name: 'minimum-value-field'
      })
    ],
    idPrefix,
    name: 'minimum-value'
  }),
  {
    custom: { Component: DefaultTemplateSwitch },
    dataTestId: `${idPrefix}-isDefault`,
    fieldName: 'isDefault',
    label: t(labelDefaultTemplate),
    type: InputType.Custom
  },
  {
    dataTestId: `${idPrefix}-comment`,
    fieldName: 'comment',
    label: t(labelComment),
    text: { multilineRows: 3 },
    type: InputType.Text
  }
];

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

// A handful of fields: one section, without a header.
export const useFormInputs = ({
  canEdit
}: {
  canEdit: boolean;
}): FormInputs => {
  const { t } = useTranslation();

  return useMemo(
    () => ({
      groups: [],
      inputs: getInputs(t)
        .map(disableWithoutWriteAccess(canEdit))
        .map((input) => ({ ...input, group: '' }))
    }),
    [canEdit, t]
  );
};
