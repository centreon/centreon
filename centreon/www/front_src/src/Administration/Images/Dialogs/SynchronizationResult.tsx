import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { SynchronizationSummary } from '../models';
import {
  labelFilesSkippedCount,
  labelMoreSkippedFiles,
  labelSkippedFileEntry,
  labelSkippedFiles,
  labelSkipReasonCount,
  labelSkipReasonInvalidContent,
  labelSkipReasons,
  labelSkipReasonTooLarge,
  labelSkipReasonUnreadable,
  labelSkipReasonUnsupportedFileName,
  labelSkipReasonUnsupportedFolderName,
  labelSkipReasonUnwritable
} from '../translatedLabels';

// The reasons the API gives; another one shows as named.
const skipReasonLabels: Record<string, string> = {
  invalid_content: labelSkipReasonInvalidContent,
  too_large: labelSkipReasonTooLarge,
  unreadable: labelSkipReasonUnreadable,
  unsupported_file_name: labelSkipReasonUnsupportedFileName,
  unsupported_folder_name: labelSkipReasonUnsupportedFolderName,
  unwritable: labelSkipReasonUnwritable
};

interface Props {
  summary: SynchronizationSummary;
}

// Why a synchronization skipped files, and every file the API lists of them,
// scrolling past a few; the snackbar tells the counts.
const SynchronizationResult = ({ summary }: Props): ReactElement => {
  const { t } = useTranslation();
  // Folder and file names are shown as found on disk: React escapes them.
  const interpolation = { escapeValue: false };

  const toReason = (reason: string): string =>
    skipReasonLabels[reason] ? t(skipReasonLabels[reason]) : reason;

  const files = summary.skipped;
  // The API lists the first files only.
  const moreCount = summary.filesSkipped - files.length;

  return (
    <div className="flex flex-col gap-3">
      <Typography className="font-medium">
        {t(labelFilesSkippedCount, { count: summary.filesSkipped })}
      </Typography>
      <ul aria-label={t(labelSkipReasons)} className="m-0 pl-5">
        {summary.skippedByReason
          .filter(({ count }) => count > 0)
          .map(({ count, reason }) => (
            <li key={reason}>
              {t(labelSkipReasonCount, {
                count,
                interpolation,
                reason: toReason(reason)
              })}
            </li>
          ))}
      </ul>
      {files.length > 0 && (
        <>
          <Typography className="font-medium">
            {t(labelSkippedFiles)}
          </Typography>
          <ul
            aria-label={t(labelSkippedFiles)}
            className="m-0 max-h-48 overflow-y-auto pl-5"
          >
            {files.map(({ file, folder, reason }) => (
              <li className="break-all" key={`${folder}/${file}`}>
                {t(labelSkippedFileEntry, {
                  file,
                  folder,
                  interpolation,
                  reason: toReason(reason)
                })}
              </li>
            ))}
          </ul>
          {moreCount > 0 && (
            <Typography className="text-text-secondary">
              {t(labelMoreSkippedFiles, { count: moreCount })}
            </Typography>
          )}
        </>
      )}
    </div>
  );
};

export default SynchronizationResult;
