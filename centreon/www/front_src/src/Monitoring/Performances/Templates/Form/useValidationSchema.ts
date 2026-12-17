import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { type ObjectSchema, object, string } from 'yup';

import {
  labelBetween,
  labelForbiddenCharacters,
  labelMaxLength,
  labelMustBeNumber,
  labelRequired
} from '../translatedLabels';

export const nameMaxLength = 200;
// The bounds the API keeps the minimum value within.
export const minimumValueLimit = 1e15;

// The API refuses them too: the legacy pages print the names as they are.
const forbiddenCharacters = /^[^<>]*$/;

export const getValidationSchema = (t: TFunction): ObjectSchema<object> =>
  object({
    // Empty for none.
    minimumValue: string()
      .trim()
      .test(
        'number',
        t(labelMustBeNumber),
        (value) => !value || Number.isFinite(Number(value))
      )
      .test(
        'range',
        t(labelBetween, {
          max: minimumValueLimit.toLocaleString(),
          min: (-minimumValueLimit).toLocaleString()
        }),
        (value) =>
          !value ||
          !Number.isFinite(Number(value)) ||
          Math.abs(Number(value)) <= minimumValueLimit
      ),
    name: string()
      .trim()
      .max(nameMaxLength, t(labelMaxLength, { max: nameMaxLength }))
      .matches(forbiddenCharacters, {
        excludeEmptyString: true,
        message: t(labelForbiddenCharacters)
      })
      .required(t(labelRequired))
  });

export const useValidationSchema = (): ObjectSchema<object> => {
  const { t } = useTranslation();

  return useMemo(() => getValidationSchema(t), [t]);
};
