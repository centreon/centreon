import type { TFunction } from 'i18next';
import { string } from 'yup';

import {
  labelMustBeAtMostCharacters,
  labelNameContainsForbiddenCharacters,
  labelRequired
} from './translatedLabels';

// Uniqueness is left to the server, which alone sees every other service or
// template.
export const serviceNameMaxLength = 200;

// The set the legacy `illegal_object_name_chars` option strips.
const forbiddenNameCharacters = /^[^~!$%^&*"|'<>?,()=]*$/;

// Written as is on a line of the engine configuration: no control character.
const hasControlCharacter = (value: string): boolean =>
  [...value].some((character) => {
    const code = character.charCodeAt(0);

    return code < 32 || code === 127;
  });

// What the server stores: trimmed, inner runs of spaces collapsed.
export const normalizeServiceName = (name: string | undefined): string =>
  (name ?? '').trim().replace(/\s{2,}/g, ' ');

// The rules of a service name, which a service template's name and alias
// follow too. Trimmed as the server normalises it, so blanks report as
// missing.
export const getServiceNameSchema = ({
  label,
  t
}: {
  // Untranslated: the field the length message names.
  label: string;
  t: TFunction;
}) =>
  string()
    .trim()
    // Measured on what the server stores.
    .test(
      'is-at-most-max-length',
      t(labelMustBeAtMostCharacters, {
        label: t(label),
        max: serviceNameMaxLength
      }),
      (value) => normalizeServiceName(value).length <= serviceNameMaxLength
    )
    .matches(forbiddenNameCharacters, t(labelNameContainsForbiddenCharacters))
    .test(
      'has-no-control-character',
      t(labelNameContainsForbiddenCharacters),
      (value) => !hasControlCharacter(value ?? '')
    )
    .required(t(labelRequired));
