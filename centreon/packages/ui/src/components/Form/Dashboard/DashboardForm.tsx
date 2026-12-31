import { equals } from 'ramda';
import { type ReactElement, useCallback, useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { number, object, type Schema, string } from 'yup';

import { Form, type FormProps } from '../../../Form';
import { InputType } from '../../../Form/Inputs/models';
import type { FormVariant } from '../Form.models';
import { FormActions, type FormActionsProps } from '../FormActions';
import type { DashboardResource } from './Dashboard.resource';
import { useStyles } from './DashboardForm.styles';
import GlobalRefreshFieldOption from './GlobalRefreshFieldOption';
import {
  labelCharacters,
  labelMustBeAtLeast,
  labelMustBeMost,
  labelRequired
} from './translatedLabels';

export type DashboardFormProps = {
  labels: DashboardFormLabels;
  // Hides the name and description, edited elsewhere.
  hidePropertiesFields?: boolean;
  onSubmit?: FormProps<DashboardResource>['submit'];
  resource?: DashboardResource;
  showRefreshIntervalFields?: boolean;
  variant?: FormVariant;
} & Pick<FormActionsProps, 'onCancel'>;

export type DashboardFormLabels = {
  actions: FormActionsProps['labels'];
  entity: Required<DashboardResource>;
};

const DashboardForm = ({
  variant = 'create',
  resource,
  labels,
  onSubmit,
  onCancel,
  hidePropertiesFields = false,
  showRefreshIntervalFields
}: DashboardFormProps): ReactElement => {
  const { classes } = useStyles();
  const { t } = useTranslation();

  const formProps = useMemo<FormProps<DashboardResource>>(
    () => ({
      initialValues: resource ?? { description: null, name: '' },
      inputs: [
        {
          fieldName: 'name',
          group: 'main',
          hideInput: () => hidePropertiesFields,
          label: labels?.entity?.name,
          required: true,
          type: InputType.Text
        },
        {
          fieldName: 'description',
          group: 'main',
          hideInput: () => hidePropertiesFields,
          label: labels?.entity?.description || '',
          text: {
            multilineRows: 3
          },
          type: InputType.Text
        },
        {
          fieldName: 'refresh.type',
          group: 'main',
          hideInput: () => !showRefreshIntervalFields,
          label: labels?.entity?.globalRefreshInterval?.title,
          radio: {
            options: [
              {
                label: <GlobalRefreshFieldOption />,
                value: 'global'
              },
              {
                label: labels?.entity?.globalRefreshInterval?.manual,
                value: 'manual'
              }
            ],
            row: false
          },
          type: InputType.Radio
        }
      ],
      submit: (values, bag) => onSubmit?.(values, bag),
      validationSchema: object({
        globalRefreshInterval: object({
          interval: number().when('type', ([type], schema) => {
            if (equals(type, 'manual')) {
              schema
                .min(1, ({ min }) => t(labelMustBeAtLeast, { min }))
                .required(t(labelRequired) as string);
            }

            return schema.nullable();
          }),
          type: string()
        }),
        // Hidden values are not validated: their error could not be seen.
        ...(!hidePropertiesFields && {
          description: string()
            .label(labels?.entity?.description || '')
            .max(
              180,
              (p) =>
                `${p.label} ${t(labelMustBeMost)} ${p.max} ${t(labelCharacters)}`
            )
            .nullable(),
          name: string()
            .label(labels?.entity?.name)
            .min(3, ({ min, label }) => t(labelMustBeAtLeast, { label, min }))
            .max(50, ({ max, label }) => t(labelMustBeMost, { label, max }))
            .required(t(labelRequired) as string)
        })
      }) as unknown as Schema<DashboardResource>
    }),
    [
      resource,
      labels,
      onSubmit,
      hidePropertiesFields,
      showRefreshIntervalFields,
      t
    ]
  );

  const Actions = useCallback(
    () => (
      <FormActions<DashboardResource>
        labels={labels?.actions}
        onCancel={onCancel}
        variant={variant}
      />
    ),
    [labels, onCancel, variant]
  );

  return (
    <div className={classes.dashboardForm}>
      <Form<DashboardResource> {...formProps} Buttons={Actions} />
    </div>
  );
};

export { DashboardForm };
