import { type Group, type InputProps, InputType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';
import { object, type Schema } from 'yup';

import type { Folder, NamedFolder } from '../models';
import { labelRequired, labelTargetFolder } from '../translatedLabels';

export interface MoveFormValues {
  folder: NamedFolder | null;
}

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

// The folder to move images to: any but the one they all are in already.
export const useMoveFormInputs = ({
  currentFolderIds,
  folders
}: {
  currentFolderIds: Array<number>;
  folders: Array<Folder>;
}): FormInputs => {
  const { t } = useTranslation();
  const group = t(labelTargetFolder);

  const isSameFolder =
    currentFolderIds.length > 0 &&
    currentFolderIds.every((id) => id === currentFolderIds[0]);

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
        autocomplete: {
          options: folders
            .filter(({ id }) => !isSameFolder || id !== currentFolderIds[0])
            .map(({ id, name }) => ({ id, name }))
        },
        dataTestId: labelTargetFolder,
        fieldName: 'folder',
        group,
        label: t(labelTargetFolder),
        required: true,
        type: InputType.SingleAutocomplete
      }
    ]
  };
};

export const useMoveValidationSchema = (): Schema<MoveFormValues> => {
  const { t } = useTranslation();

  return object({
    folder: object().nullable().required(t(labelRequired))
  }) as unknown as Schema<MoveFormValues>;
};
