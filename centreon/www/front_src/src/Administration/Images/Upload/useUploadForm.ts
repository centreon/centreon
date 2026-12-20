import { type Group, type InputProps, InputType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';
import { mixed, object, type Schema, string } from 'yup';

import { folderNameInput, useFolderNameSchema } from '../Dialogs/useFolderForm';
import type { Folder, UploadFormValues } from '../models';
import {
  labelCommentForAll,
  labelDestination,
  labelExistingFolder,
  labelFolder,
  labelFolderName,
  labelNewFolderOption,
  labelRequired
} from '../translatedLabels';

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

const isNewFolder = (values: object): boolean =>
  (values as UploadFormValues).folderMode === 'new';

// Where the files go and the comment they get. A new folder is offered only
// to the users allowed to create one.
export const useUploadFormInputs = ({
  canCreateFolder,
  folders
}: {
  canCreateFolder: boolean;
  folders: Array<Folder>;
}): FormInputs => {
  const { t } = useTranslation();
  const group = t(labelDestination);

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
      ...(canCreateFolder
        ? [
            {
              dataTestId: labelDestination,
              fieldName: 'folderMode',
              group,
              label: t(labelDestination),
              radio: {
                options: [
                  { label: t(labelExistingFolder), value: 'existing' },
                  { label: t(labelNewFolderOption), value: 'new' }
                ],
                row: true
              },
              type: InputType.Radio
            } as InputProps
          ]
        : []),
      {
        autocomplete: {
          options: folders.map(({ id, name }) => ({ id, name }))
        },
        dataTestId: labelFolder,
        fieldName: 'folder',
        group,
        hideInput: isNewFolder,
        label: t(labelFolder),
        required: true,
        type: InputType.SingleAutocomplete
      },
      {
        ...folderNameInput({
          fieldName: 'newFolderName',
          group,
          label: labelFolderName,
          t
        }),
        hideInput: (values) => !isNewFolder(values)
      },
      {
        dataTestId: labelCommentForAll,
        fieldName: 'comment',
        group,
        label: t(labelCommentForAll),
        text: { multilineRows: 2 },
        type: InputType.Text
      }
    ]
  };
};

export const useUploadValidationSchema = (): Schema<UploadFormValues> => {
  const { t } = useTranslation();
  const folderName = useFolderNameSchema();

  return object({
    comment: string(),
    folder: mixed().when('folderMode', ([folderMode], schema) =>
      folderMode === 'new'
        ? schema.nullable()
        : schema.nullable().required(t(labelRequired))
    ),
    folderMode: string(),
    newFolderName: string().when('folderMode', ([folderMode], schema) =>
      folderMode === 'new' ? folderName : schema
    )
  }) as unknown as Schema<UploadFormValues>;
};
