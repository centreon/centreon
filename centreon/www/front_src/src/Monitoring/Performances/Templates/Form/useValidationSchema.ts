import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { type ObjectSchema, object, string } from 'yup';

import {
  labelMaxLength,
  labelMustBeNumber,
  labelRequired
} from '../translatedLabels';

export const nameMaxLength = 200;

export const getValidationSchema = (t: TFunction): ObjectSchema<object> =>
  object({
    // Empty for none.
    minimumValue: string()
      .trim()
      .test(
        'number',
        t(labelMustBeNumber),
        (value) => !value || Number.isFinite(Number(value))
      ),
    name: string()
      .trim()
      .max(nameMaxLength, t(labelMaxLength, { max: nameMaxLength }))
      .required(t(labelRequired))
  });

export const useValidationSchema = (): ObjectSchema<object> => {
  const { t } = useTranslation();

  return useMemo(() => getValidationSchema(t), [t]);
};
