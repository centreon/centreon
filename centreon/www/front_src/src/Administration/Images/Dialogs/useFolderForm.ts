import { type Group, type InputProps, InputType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';
import { object, type Schema, string } from 'yup';

import type { FolderFormValues } from '../models';
import {
  labelComment,
  labelCommentTooLong,
  labelFolderName,
  labelFolderNameReserved,
  labelNamePattern,
  labelNameTooLong,
  labelRequired
} from '../translatedLabels';
import {
  commentMaxLength,
  type FolderNameError,
  folderNameMaxLength,
  getFolderNameError
} from '../utils';

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

// The name is checked as it is typed: it names a directory on the server, so
// a forbidden character says so at once rather than on leaving the field.
export const folderNameInput = ({
  fieldName,
  group,
  label,
  t
}: {
  fieldName: string;
  group: string;
  label: string;
  t: (key: string) => string;
}): InputProps => ({
  change: ({ setFieldTouched, setFieldValue, value }) => {
    setFieldValue(fieldName, value, true);
    setFieldTouched(fieldName, true, false);
  },
  dataTestId: label,
  fieldName,
  group,
  label: t(label),
  required: true,
  type: InputType.Text
});

export const useFolderFormInputs = (): FormInputs => {
  const { t } = useTranslation();
  const group = t(labelFolderName);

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
      folderNameInput({ fieldName: 'name', group, label: labelFolderName, t }),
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

export const folderNameErrorLabels: Record<FolderNameError, string> = {
  pattern: labelNamePattern,
  required: labelRequired,
  reserved: labelFolderNameReserved,
  tooLong: labelNameTooLong
};

// What the API checks too: it stays the authority, this only spares a request
// it would refuse.
export const useFolderNameSchema = () => {
  const { t } = useTranslation();

  return string().test('folder-name', (name, { createError }) => {
    const error = getFolderNameError(name ?? '');

    return error === null
      ? true
      : createError({
          message: t(folderNameErrorLabels[error], { max: folderNameMaxLength })
        });
  });
};

export const useFolderValidationSchema = (): Schema<FolderFormValues> => {
  const { t } = useTranslation();
  const name = useFolderNameSchema();

  return object({
    comment: string().max(
      commentMaxLength,
      t(labelCommentTooLong, { max: commentMaxLength })
    ),
    name
  }) as unknown as Schema<FolderFormValues>;
};
