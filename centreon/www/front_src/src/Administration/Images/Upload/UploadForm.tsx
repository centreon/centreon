import { Form } from '@centreon/ui';

import type { FormikHelpers } from 'formik';
import { useAtomValue } from 'jotai';
import { type ReactElement, useState } from 'react';

import { createdFolderDecoder } from '../api/decoders';
import { filtersAtom } from '../atoms';
import { useFolderFormErrors } from '../hooks/useFolderFormErrors';
import { useFolderMutations } from '../hooks/useFolderMutations';
import { usePermissions } from '../hooks/usePermissions';
import type { Folder, UploadFormValues } from '../models';
import UploadFooter from './UploadFooter';
import {
  useUploadFormInputs,
  useUploadValidationSchema
} from './useUploadForm';
import { useUploads } from './useUploads';

interface Props {
  folders: Array<Folder>;
}

// Where the files go and the comment they get. Its first values are set once:
// the folders changing, as when the first one is created, do not start the
// form over and lose what was picked and typed.
const UploadForm = ({ folders }: Props): ReactElement => {
  const { isFolderAdmin } = usePermissions();
  const filters = useAtomValue(filtersAtom);
  const { createFolder } = useFolderMutations();
  const tellFolderError = useFolderFormErrors();
  const { start } = useUploads();

  const { groups, inputs } = useUploadFormInputs({
    canCreateFolder: isFolderAdmin,
    folders
  });
  const validationSchema = useUploadValidationSchema();

  const [initialValues] = useState((): UploadFormValues => {
    // The folder the listing shows, if any.
    const defaultFolder = folders.find(({ id }) => id === filters.folderId);

    return {
      comment: '',
      folder: defaultFolder
        ? { id: defaultFolder.id, name: defaultFolder.name }
        : null,
      folderMode: isFolderAdmin && folders.length === 0 ? 'new' : 'existing',
      newFolderName: ''
    };
  });

  const submit = async (
    values: UploadFormValues,
    { setFieldError, setSubmitting, setValues }: FormikHelpers<UploadFormValues>
  ): Promise<void> => {
    if (values.folderMode === 'existing') {
      if (values.folder) {
        start({ comment: values.comment, folderId: values.folder.id });
      }
      setSubmitting(false);

      return;
    }

    // The folder is created first, then the files go into it: several
    // uploads at once must not each try to create it.
    const outcome = await createFolder({ name: values.newFolderName });
    setSubmitting(false);

    if (outcome.error) {
      tellFolderError(outcome.error, (message) =>
        setFieldError('newFolderName', message)
      );

      return;
    }

    const created = createdFolderDecoder.decode(outcome.response);

    if (!created.isOk()) {
      return;
    }

    // The next files go to the same folder, now an existing one.
    setValues({
      ...values,
      folder: { id: created.value.id, name: values.newFolderName },
      folderMode: 'existing',
      newFolderName: ''
    });
    start({ comment: values.comment, folderId: created.value.id });
  };

  return (
    <Form<UploadFormValues>
      Buttons={UploadFooter}
      groups={groups}
      initialValues={initialValues}
      inputs={inputs}
      submit={submit}
      validateOnMount
      validationSchema={validationSchema}
    />
  );
};

export default UploadForm;
