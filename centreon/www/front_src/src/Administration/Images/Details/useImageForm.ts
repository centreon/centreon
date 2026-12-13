import { type Group, type InputProps, InputType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';
import { object, type Schema, string } from 'yup';

import type { Folder, ImageFormValues } from '../models';
import {
  labelComment,
  labelCommentTooLong,
  labelEdit,
  labelFolder,
  labelName,
  labelNamePattern,
  labelNameTooLong,
  labelRequired
} from '../translatedLabels';
import {
  commentMaxLength,
  getImageNameError,
  type ImageNameError,
  imageNameMaxLength
} from '../utils';

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

export const useImageFormInputs = (folders: Array<Folder>): FormInputs => {
  const { t } = useTranslation();
  const group = t(labelEdit);

  return {
    groups: [
      {
        isDividerHidden: true,
        name: group,
        order: 1,
        titleAttributes: { className: 'sr-only' }
      }
    ],
    inputs: [
      {
        // Checked as typed: the name of a file on the server.
        change: ({ setFieldTouched, setFieldValue, value }) => {
          setFieldValue('name', value, true);
          setFieldTouched('name', true, false);
        },
        dataTestId: labelName,
        fieldName: 'name',
        group,
        label: t(labelName),
        required: true,
        type: InputType.Text
      },
      {
        autocomplete: {
          options: folders.map(({ id, name }) => ({ id, name }))
        },
        dataTestId: labelFolder,
        fieldName: 'folder',
        group,
        label: t(labelFolder),
        required: true,
        type: InputType.SingleAutocomplete
      },
      {
        dataTestId: labelComment,
        fieldName: 'comment',
        group,
        label: t(labelComment),
        text: { multilineRows: 3 },
        type: InputType.Text
      }
    ]
  };
};

const imageNameErrorLabels: Record<ImageNameError, string> = {
  pattern: labelNamePattern,
  required: labelRequired,
  tooLong: labelNameTooLong
};

// What the API checks too: it stays the authority, this only spares a request
// it would refuse. The name is checked only once changed: an image named
// before the rule, with dots or accents, keeps its name while its folder or
// comment changes, as a rename alone is sent with the name.
export const useImageValidationSchema = (
  currentName: string
): Schema<ImageFormValues> => {
  const { t } = useTranslation();

  return object({
    comment: string().max(
      commentMaxLength,
      t(labelCommentTooLong, { max: commentMaxLength })
    ),
    folder: object().nullable().required(t(labelRequired)),
    name: string().test('image-name', (name, { createError }) => {
      if ((name ?? '').trim() === currentName) {
        return true;
      }

      const error = getImageNameError(name ?? '');

      return error === null
        ? true
        : createError({
            message: t(imageNameErrorLabels[error], {
              max: imageNameMaxLength
            })
          });
    })
  }) as unknown as Schema<ImageFormValues>;
};
