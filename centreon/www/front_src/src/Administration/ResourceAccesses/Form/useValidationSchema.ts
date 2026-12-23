import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { type ObjectSchema, object, string } from 'yup';

import {
  labelForbiddenCharacters,
  labelMaxLength,
  labelRequired
} from '../translatedLabels';

export const textMaxLength = 255;

const htmlEntity = /&(?:#\d+|#x[\da-f]+|[a-z][a-z\d]*);/i;

// Angle brackets, ASCII control characters and HTML entities, which the API
// refuses too.
const hasForbiddenCharacters = (value: string): boolean =>
  htmlEntity.test(value) ||
  [...value].some((character) => {
    const code = character.charCodeAt(0);

    return character === '<' || character === '>' || code < 32 || code === 127;
  });

export const getValidationSchema = (t: TFunction): ObjectSchema<object> => {
  const text = string()
    .trim()
    .max(textMaxLength, t(labelMaxLength, { max: textMaxLength }))
    .test(
      'forbidden-characters',
      t(labelForbiddenCharacters),
      (value) => !value || !hasForbiddenCharacters(value)
    );

  return object({ description: text, name: text.required(t(labelRequired)) });
};

export const useValidationSchema = (): ObjectSchema<object> => {
  const { t } = useTranslation();

  return useMemo(() => getValidationSchema(t), [t]);
};
