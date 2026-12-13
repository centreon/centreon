import { Form } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { type FormikHelpers, useFormikContext } from 'formik';
import { useAtomValue } from 'jotai';
import { useTranslation } from 'react-i18next';

import { createdFolderDecoder } from '../api/decoders';
import { filtersAtom, uploadAtom } from '../atoms';
import { useFolderMutations } from '../hooks/useFolderMutations';
import { useFolders } from '../hooks/useFolders';
import { usePermissions } from '../hooks/usePermissions';
import type { UploadFormValues } from '../models';
import {
  labelClearFinished,
  labelConflictsPending,
  labelFileList,
  labelFolderExists,
  labelOverwriteAll,
  labelSkipAll,
  labelUploadCount,
  labelUploadSummary
} from '../translatedLabels';
import DropZone from './DropZone';
import UploadItemRow from './UploadItemRow';
import {
  getConflictCount,
  getReadyCount,
  getSummary,
  isFinished,
  isSettled
} from './uploadState';
import {
  useUploadFormInputs,
  useUploadValidationSchema
} from './useUploadForm';
import { useUploads } from './useUploads';

// Under the destination and the comment: the files, their progress, the
// choices their conflicts ask for, what the batch did, and the upload.
const UploadFooter = (): JSX.Element => {
  const { t } = useTranslation();
  const state = useAtomValue(uploadAtom);
  const { addFiles, clearFinished, removeFile, resolve, resolveAll } =
    useUploads();
  const { isSubmitting, isValid, submitForm } = useFormikContext();

  const readyCount = getReadyCount(state);
  const conflictCount = getConflictCount(state);
  const summary = getSummary(state);
  const hasBatchEnded =
    state.target !== null &&
    isSettled(state) &&
    summary.uploaded + summary.overwritten + summary.skipped + summary.failed >
      0;

  return (
    <div className="flex flex-col gap-4 pt-2">
      <DropZone onFiles={addFiles} />
      {state.items.length > 0 && (
        <ul aria-label={t(labelFileList)} className="m-0 list-none p-0">
          {state.items.map((item) => (
            <UploadItemRow
              item={item}
              key={item.id}
              onRemove={() => removeFile(item.id)}
              onResolve={(decision) => resolve(item.id, decision)}
            />
          ))}
        </ul>
      )}
      {conflictCount > 0 && (
        <div className="flex flex-wrap items-center gap-2 rounded-sm bg-background-default p-3">
          <span className="flex-1 text-sm text-text-primary">
            {t(labelConflictsPending)}
          </span>
          <Button
            onClick={() => resolveAll('overwrite')}
            size="small"
            variant="secondary"
          >
            {t(labelOverwriteAll, { count: conflictCount })}
          </Button>
          <Button
            onClick={() => resolveAll('skip')}
            size="small"
            variant="ghost"
          >
            {t(labelSkipAll, { count: conflictCount })}
          </Button>
        </div>
      )}
      {hasBatchEnded && (
        <p className="m-0 text-sm font-medium text-text-primary" role="status">
          {t(labelUploadSummary, { ...summary })}
        </p>
      )}
      <div className="flex justify-end gap-3">
        {state.items.some(isFinished) && (
          <Button onClick={clearFinished} size="small" variant="ghost">
            {t(labelClearFinished)}
          </Button>
        )}
        <Button
          disabled={readyCount === 0 || !isValid || isSubmitting}
          onClick={submitForm}
          size="small"
        >
          {t(labelUploadCount, { count: readyCount })}
        </Button>
      </div>
    </div>
  );
};

// Uploads images into a folder, several at once, each with its progress.
// The panel stays open once done, to show what happened to each file.
const UploadPanel = (): JSX.Element => {
  const { t } = useTranslation();
  const { isFolderAdmin } = usePermissions();
  const { folders } = useFolders();
  const filters = useAtomValue(filtersAtom);
  const { createFolder } = useFolderMutations();
  const { start } = useUploads();

  const { groups, inputs } = useUploadFormInputs({
    canCreateFolder: isFolderAdmin,
    folders
  });
  const validationSchema = useUploadValidationSchema();

  // The folder the listing shows, if any.
  const defaultFolder = folders.find(({ id }) => id === filters.folderId);
  const hasFolders = folders.length > 0;

  // Formik starts over only when these values change, not on every change
  // of the folders: what was picked and typed stays.
  const initialValues: UploadFormValues = {
    comment: '',
    folder: defaultFolder
      ? { id: defaultFolder.id, name: defaultFolder.name }
      : null,
    folderMode: isFolderAdmin && !hasFolders ? 'new' : 'existing',
    newFolderName: ''
  };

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
      // Any other refusal is reported by the request itself.
      if (outcome.error.statusCode === 409) {
        setFieldError('newFolderName', t(labelFolderExists));
      }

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
    <div className="p-5">
      <Form<UploadFormValues>
        Buttons={UploadFooter}
        groups={groups}
        initialValues={initialValues}
        inputs={inputs}
        submit={submit}
        validateOnMount
        validationSchema={validationSchema}
      />
    </div>
  );
};

export default UploadPanel;
