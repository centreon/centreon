import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import {
  boolean,
  mixed,
  number,
  type ObjectSchema,
  object,
  type Schema,
  string
} from 'yup';

import {
  labelBetween,
  labelForbiddenCharacters,
  labelInteger,
  labelInvalidColor,
  labelMaxBytes,
  labelMaxLength,
  labelRequired,
  labelUnreadableMetricName
} from '../translatedLabels';
import {
  getByteLength,
  hasForbiddenCharacters,
  isReadableByTheGraphs
} from './metricPattern';

export const nameMaxLength = 255;
export const metricNameMaxLength = 200;
export const legendMaxLength = 200;
// In bytes, as the API counts it.
export const commentMaxLength = 65535;

const hexColor = /^#[\da-f]{6}$/i;

// An emptied number field holds `''`: not a number, but nothing typed.
const toOptionalNumber = (value: unknown, originalValue: unknown) =>
  originalValue === '' ? undefined : value;

// The API refuses them too: the legacy graphs print these texts as they are.
const getText = ({ max, t }: { max: number; t: TFunction }) =>
  string()
    .trim()
    .max(max, t(labelMaxLength, { max }))
    .test(
      'forbidden-characters',
      t(labelForbiddenCharacters),
      (value) => !value || !hasForbiddenCharacters(value)
    );

const getColor = (t: TFunction) =>
  string()
    .trim()
    .matches(hexColor, {
      excludeEmptyString: true,
      message: t(labelInvalidColor)
    });

const getInteger = ({
  max,
  min,
  t
}: {
  max: number;
  min: number;
  t: TFunction;
}) =>
  number()
    .transform(toOptionalNumber)
    .typeError(t(labelInteger))
    .integer(t(labelInteger))
    .min(min, t(labelBetween, { max, min }))
    .max(max, t(labelBetween, { max, min }));

// A rule applies only while the form shows its field: a hidden field the user
// cannot fix must not block the save. The payload leaves out what it holds
// when the API would refuse it.
const whenShown = (
  field: string,
  isShown: (value: unknown) => boolean,
  getSchema: () => Schema
) => mixed().when(field, ([value]) => (isShown(value) ? getSchema() : mixed()));

export const getValidationSchema = (t: TFunction): ObjectSchema<object> =>
  object({
    areaColor: whenShown('isFilled', Boolean, () => getColor(t)),
    colorMode: mixed().oneOf(['manual', 'random']).required(),
    comment: string()
      .trim()
      .test(
        'max-bytes',
        t(labelMaxBytes, { max: commentMaxLength }),
        (value) => !value || getByteLength(value) <= commentMaxLength
      ),
    isDefault: boolean(),
    // Disabled on the default curve, which is saved without one.
    legend: whenShown(
      'isDefault',
      (isDefault) => !isDefault,
      () => getText({ max: legendMaxLength, t })
    ),
    lineColor: whenShown(
      'colorMode',
      (colorMode) => colorMode === 'manual',
      () => getColor(t).required(t(labelRequired))
    ),
    metricName: getText({ max: metricNameMaxLength, t })
      .required(t(labelRequired))
      .test(
        'readable-by-the-graphs',
        t(labelUnreadableMetricName),
        (value) => !value || isReadableByTheGraphs(value)
      ),
    name: getText({ max: nameMaxLength, t }).required(t(labelRequired)),
    order: whenShown('isStacked', Boolean, () =>
      getInteger({ max: 100, min: 1, t }).nullable()
    ),
    scope: mixed().oneOf(['all', 'service']).required(),
    service: object()
      .nullable()
      .when('scope', ([scope], schema) =>
        scope === 'service' ? schema.required(t(labelRequired)) : schema
      ),
    // No 0: the graphs read it as no setting.
    transparency: whenShown('isFilled', Boolean, () =>
      getInteger({ max: 100, min: 1, t }).required(t(labelRequired))
    )
  });

export const useValidationSchema = (): ObjectSchema<object> => {
  const { t } = useTranslation();

  return useMemo(() => getValidationSchema(t), [t]);
};
