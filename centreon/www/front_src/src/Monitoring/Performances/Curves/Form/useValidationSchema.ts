import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { boolean, mixed, number, type ObjectSchema, object, string } from 'yup';

import {
  labelBetween,
  labelForbiddenCharacters,
  labelInteger,
  labelInvalidColor,
  labelMaxLength,
  labelRequired
} from '../translatedLabels';

export const nameMaxLength = 255;
export const metricNameMaxLength = 200;
export const legendMaxLength = 200;

const hexColor = /^#[\da-f]{6}$/i;

// An emptied number field holds `''`: not a number, but nothing typed.
const toOptionalNumber = (value: unknown, originalValue: unknown) =>
  originalValue === '' ? undefined : value;

// The API refuses them too: the legacy graphs print these texts as they are.
const forbiddenCharacters = /^[^<>]*$/;

const getText = ({ max, t }: { max: number; t: TFunction }) =>
  string()
    .trim()
    .max(max, t(labelMaxLength, { max }))
    .matches(forbiddenCharacters, {
      excludeEmptyString: true,
      message: t(labelForbiddenCharacters)
    });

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

export const getValidationSchema = (t: TFunction): ObjectSchema<object> =>
  object({
    areaColor: getColor(t),
    colorMode: mixed().oneOf(['manual', 'random']).required(),
    isDefault: boolean(),
    legend: getText({ max: legendMaxLength, t }),
    lineColor: getColor(t).when('colorMode', ([colorMode], schema) =>
      colorMode === 'manual' ? schema.required(t(labelRequired)) : schema
    ),
    metricName: getText({ max: metricNameMaxLength, t }).required(
      t(labelRequired)
    ),
    name: getText({ max: nameMaxLength, t }).required(t(labelRequired)),
    order: getInteger({ max: 100, min: 1, t }).nullable(),
    scope: mixed().oneOf(['all', 'service']).required(),
    service: object()
      .nullable()
      .when('scope', ([scope], schema) =>
        scope === 'service' ? schema.required(t(labelRequired)) : schema
      ),
    // Only asked for a filled curve. No 0: the graphs read it as no setting.
    transparency: getInteger({ max: 100, min: 1, t }).when(
      'isFilled',
      ([isFilled], schema) =>
        isFilled ? schema.required(t(labelRequired)) : schema
    )
  });

export const useValidationSchema = (): ObjectSchema<object> => {
  const { t } = useTranslation();

  return useMemo(() => getValidationSchema(t), [t]);
};
