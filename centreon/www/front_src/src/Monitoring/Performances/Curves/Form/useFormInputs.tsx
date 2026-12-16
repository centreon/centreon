import {
  type Group,
  type InputProps,
  type InputPropsWithoutGroup,
  InputType
} from '@centreon/ui';

import type { FormikValues } from 'formik';
import type { TFunction } from 'i18next';
import { type JSX, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { disableWithoutWriteAccess } from '../../../../Configuration/ResourceForm/formInputs';
import {
  getBlock,
  stackedColumns,
  twoColumns,
  twoColumnsFromNarrow
} from '../../../../Configuration/ResourceForm/grid';
import DefaultSwitch from '../../shared/DefaultSwitch';
import Hint from '../../shared/Hint';
import {
  labelAllServices,
  labelAppearance,
  labelAppliesTo,
  labelAreaColor,
  labelAreaColorPlaceholder,
  labelColorMode,
  labelComment,
  labelDefaultCurve,
  labelDefaultCurveHelper,
  labelDefaultCurveLegendHelper,
  labelDefaultCurveLocked,
  labelFillArea,
  labelGeneral,
  labelInvertCurve,
  labelLegend,
  labelLegendName,
  labelLegendNameHelper,
  labelLegendValues,
  labelLineColor,
  labelManual,
  labelMetricName,
  labelName,
  labelOneService,
  labelOrder,
  labelPreview,
  labelRandom,
  labelRandomColorHelper,
  labelRoundMinMax,
  labelService,
  labelShowAverage,
  labelShowMaximum,
  labelShowMinimum,
  labelStackCurve,
  labelTransparency
} from '../translatedLabels';
import ColorField from './ColorField';
import MetricNameField from './MetricNameField';
import ServiceField from './ServiceField';
import StylePreview from './StylePreview';

const idPrefix = 'curve-form';

const legendValuesColumns = 'grid-cols-1 @[600px]:grid-cols-3';

// Falls back on the line colour while empty, as the graphs do.
const AreaColorField = (props: InputPropsWithoutGroup): JSX.Element => (
  <ColorField {...props} fallbackFieldName="lineColor" />
);

// The default curve has no legend: the metric name is shown.
const DefaultCurveSwitch = (props: InputPropsWithoutGroup): JSX.Element => (
  <DefaultSwitch
    {...props}
    labelHelper={labelDefaultCurveHelper}
    labelLocked={labelDefaultCurveLocked}
    onCheck={(setFieldValue) => setFieldValue('legend', '')}
  />
);

const getSwitch = ({
  fieldName,
  hideInput,
  label
}: {
  fieldName: string;
  hideInput?: (values: FormikValues) => boolean;
  label: string;
}): InputPropsWithoutGroup => ({
  dataTestId: `${idPrefix}-${fieldName}`,
  fieldName,
  hideInput,
  label,
  type: InputType.Switch
});

const getHint = ({
  hideInput,
  label,
  name
}: {
  hideInput: (values: FormikValues) => boolean;
  label: string;
  name: string;
}): InputPropsWithoutGroup => ({
  custom: { Component: Hint },
  fieldName: name,
  hideInput,
  label,
  type: InputType.Custom
});

const getGeneralInputs = (t: TFunction): Array<InputPropsWithoutGroup> => [
  getBlock({
    className: twoColumnsFromNarrow,
    columns: [
      {
        dataTestId: `${idPrefix}-name`,
        fieldName: 'name',
        label: t(labelName),
        required: true,
        type: InputType.Text
      },
      {
        custom: { Component: MetricNameField },
        dataTestId: `${idPrefix}-metric-name`,
        fieldName: 'metricName',
        label: t(labelMetricName),
        required: true,
        type: InputType.Custom
      }
    ],
    idPrefix,
    name: 'identity'
  }),
  getBlock({
    columns: [
      {
        dataTestId: `${idPrefix}-scope`,
        fieldName: 'scope',
        label: t(labelAppliesTo),
        segmentedButtons: {
          options: [
            { label: labelAllServices, value: 'all' },
            { label: labelOneService, value: 'service' }
          ]
        },
        type: InputType.SegmentedButtons
      },
      {
        // Under the choice it depends on, as wide as the fields above.
        ...getBlock({
          className: twoColumnsFromNarrow,
          columns: [
            {
              custom: { Component: ServiceField },
              dataTestId: `${idPrefix}-service`,
              fieldName: 'service',
              label: t(labelService),
              required: true,
              type: InputType.Custom
            }
          ],
          idPrefix,
          name: 'service'
        }),
        hideInput: (values) => values.scope !== 'service'
      }
    ],
    idPrefix,
    name: 'scope'
  }),
  {
    custom: { Component: DefaultCurveSwitch },
    dataTestId: `${idPrefix}-isDefault`,
    fieldName: 'isDefault',
    label: t(labelDefaultCurve),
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

const getAppearanceInputs = (t: TFunction): Array<InputPropsWithoutGroup> => [
  getBlock({
    className: twoColumnsFromNarrow,
    columnSeparator: true,
    columns: [
      getBlock({
        columns: [
          {
            dataTestId: `${idPrefix}-colorMode`,
            fieldName: 'colorMode',
            label: t(labelColorMode),
            segmentedButtons: {
              options: [
                { label: labelManual, value: 'manual' },
                { label: labelRandom, value: 'random' }
              ]
            },
            type: InputType.SegmentedButtons
          },
          {
            custom: { Component: ColorField },
            dataTestId: `${idPrefix}-lineColor`,
            fieldName: 'lineColor',
            hideInput: (values) => values.colorMode !== 'manual',
            label: t(labelLineColor),
            required: true,
            type: InputType.Custom
          },
          getHint({
            hideInput: (values) => values.colorMode !== 'random',
            label: t(labelRandomColorHelper),
            name: 'random-color-hint'
          }),
          getSwitch({ fieldName: 'isFilled', label: t(labelFillArea) }),
          {
            ...getBlock({
              className: twoColumns,
              columns: [
                {
                  custom: { Component: AreaColorField },
                  dataTestId: `${idPrefix}-areaColor`,
                  fieldName: 'areaColor',
                  label: t(labelAreaColor),
                  text: { placeholder: t(labelAreaColorPlaceholder) },
                  type: InputType.Custom
                },
                {
                  dataTestId: `${idPrefix}-transparency`,
                  fieldName: 'transparency',
                  label: t(labelTransparency),
                  required: true,
                  text: {
                    endAdornment: <span>%</span>,
                    min: 1,
                    type: 'number'
                  },
                  type: InputType.Text
                }
              ],
              idPrefix,
              name: 'area'
            }),
            hideInput: (values) => !values.isFilled
          },
          getSwitch({ fieldName: 'isStacked', label: t(labelStackCurve) }),
          {
            ...getBlock({
              className: twoColumns,
              columns: [
                {
                  dataTestId: `${idPrefix}-order`,
                  fieldName: 'order',
                  label: t(labelOrder),
                  text: { min: 1, type: 'number' },
                  type: InputType.Text
                }
              ],
              idPrefix,
              name: 'stack'
            }),
            hideInput: (values) => !values.isStacked
          },
          getSwitch({ fieldName: 'isInverted', label: t(labelInvertCurve) })
        ],
        idPrefix,
        name: 'appearance-fields'
      }),
      {
        custom: { Component: StylePreview },
        fieldName: 'preview',
        label: t(labelPreview),
        type: InputType.Custom
      }
    ],
    idPrefix,
    name: 'appearance'
  })
];

const getLegendInputs = (t: TFunction): Array<InputPropsWithoutGroup> => [
  getBlock({
    className: twoColumnsFromNarrow,
    columns: [
      getBlock({
        className: stackedColumns,
        columns: [
          {
            dataTestId: `${idPrefix}-legend`,
            fieldName: 'legend',
            getDisabled: (values) => !!values.isDefault,
            label: t(labelLegendName),
            type: InputType.Text
          },
          getHint({
            hideInput: (values) => !!values.isDefault,
            label: t(labelLegendNameHelper),
            name: 'legend-hint'
          }),
          getHint({
            hideInput: (values) => !values.isDefault,
            label: t(labelDefaultCurveLegendHelper),
            name: 'default-legend-hint'
          })
        ],
        idPrefix,
        name: 'legend-name'
      })
    ],
    idPrefix,
    name: 'legend'
  }),
  getBlock({
    className: legendValuesColumns,
    columns: [
      getSwitch({ fieldName: 'showMinimum', label: t(labelShowMinimum) }),
      getSwitch({ fieldName: 'showMaximum', label: t(labelShowMaximum) }),
      getSwitch({ fieldName: 'showAverage', label: t(labelShowAverage) })
    ],
    idPrefix,
    name: 'legend-values',
    title: t(labelLegendValues)
  }),
  getSwitch({ fieldName: 'roundMinMax', label: t(labelRoundMinMax) })
];

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

export const useFormInputs = ({
  canEdit
}: {
  canEdit: boolean;
}): FormInputs => {
  const { t } = useTranslation();

  return useMemo(() => {
    const sections = [
      { inputs: getGeneralInputs(t), label: labelGeneral },
      { inputs: getAppearanceInputs(t), label: labelAppearance },
      { inputs: getLegendInputs(t), label: labelLegend }
    ];

    // Told apart by their headers, as the configuration forms are.
    const groups: Array<Group> = sections.map(({ label }, index) => ({
      isDividerHidden: true,
      name: t(label),
      order: index + 1
    }));

    const inputs: Array<InputProps> = sections.flatMap(({ inputs, label }) =>
      inputs.map((input) => ({ ...input, group: t(label) }))
    );

    return {
      groups,
      inputs: inputs.map(disableWithoutWriteAccess(canEdit))
    };
  }, [canEdit, t]);
};
