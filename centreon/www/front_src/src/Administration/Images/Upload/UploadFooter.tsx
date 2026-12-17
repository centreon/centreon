import { Button } from '@centreon/ui/components';

import { useFormikContext } from 'formik';
import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { uploadAtom } from '../atoms';
import {
  labelClearFinished,
  labelConflictsPending,
  labelFileList,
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
  hasStarted,
  isFinished,
  isSettled
} from './uploadState';
import { useUploads } from './useUploads';

// Under the destination and the comment: the files, their progress, the
// choices their conflicts ask for, what the batch did, and the upload.
const UploadFooter = (): ReactElement => {
  const { t } = useTranslation();
  const state = useAtomValue(uploadAtom);
  const { addFiles, clearFinished, removeFile, resolve, resolveAll } =
    useUploads();
  const { isSubmitting, isValid, submitForm } = useFormikContext();

  const readyCount = getReadyCount(state);
  const conflictCount = getConflictCount(state);
  const summary = getSummary(state);
  const hasBatchEnded =
    hasStarted(state) &&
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
      {/* Always there, so that assistive technologies announce the summary
          when it fills. */}
      <p className="m-0 text-sm font-medium text-text-primary" role="status">
        {hasBatchEnded ? t(labelUploadSummary, { ...summary }) : ''}
      </p>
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

export default UploadFooter;
