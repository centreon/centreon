import CloseIcon from '@mui/icons-material/Close';
import InsertDriveFileOutlinedIcon from '@mui/icons-material/InsertDriveFileOutlined';
import { LinearProgress } from '@mui/material';

import { IconButton, useLocale } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import Checkerboard from '../Checkerboard';
import { toIntlLocale } from '../dates';
import type { RefusalReason, UploadItem } from '../models';
import {
  labelNameTaken,
  labelOverwrite,
  labelOverwriteFile,
  labelReady,
  labelRefusedEmpty,
  labelRefusedSize,
  labelRefusedType,
  labelRemoveFile,
  labelReplaced,
  labelSkip,
  labelSkipFile,
  labelSkipped,
  labelUploaded,
  labelUploading,
  labelWaiting
} from '../translatedLabels';
import { formatSize } from '../utils';
import type { ConflictDecision } from './uploadState';
import { isRemovable } from './uploadState';

const refusalLabels: Record<RefusalReason, string> = {
  empty: labelRefusedEmpty,
  size: labelRefusedSize,
  type: labelRefusedType
};

const errorText = 'text-error-dark dark:text-error-light';
const successText = 'text-success-dark dark:text-success-light';

interface Props {
  item: UploadItem;
  onRemove: () => void;
  onResolve: (decision: ConflictDecision) => void;
}

// A file of the upload: its thumbnail, name and size, then where it is, from
// picked to sent, with the choice to make when its name is taken.
const UploadItemRow = ({ item, onRemove, onResolve }: Props): ReactElement => {
  const { t } = useTranslation();
  const locale = toIntlLocale(useLocale());
  const { file, previewUrl, status } = item;
  // The API's text: React escapes it already.
  const interpolation = { escapeValue: false };

  const renderStatus = (): ReactElement => {
    switch (status.kind) {
      case 'refused':
        return (
          <span className={errorText}>{t(refusalLabels[status.reason])}</span>
        );
      case 'ready':
        return <span>{t(labelReady)}</span>;
      case 'queued':
        return <span>{t(labelWaiting)}</span>;
      case 'uploading':
        return (
          <LinearProgress
            aria-label={t(labelUploading, { interpolation, name: file.name })}
            className="mt-1"
            value={Math.round(status.progress * 100)}
            variant="determinate"
          />
        );
      case 'conflict':
        return (
          <span className="flex flex-col gap-1">
            <span>{t(labelNameTaken)}</span>
            <span className="flex gap-2">
              <Button
                aria-label={t(labelOverwriteFile, {
                  interpolation,
                  name: file.name
                })}
                onClick={() => onResolve('overwrite')}
                size="small"
                variant="secondary"
              >
                {t(labelOverwrite)}
              </Button>
              <Button
                aria-label={t(labelSkipFile, {
                  interpolation,
                  name: file.name
                })}
                onClick={() => onResolve('skip')}
                size="small"
                variant="ghost"
              >
                {t(labelSkip)}
              </Button>
            </span>
          </span>
        );
      case 'uploaded':
        return (
          <span className={successText}>
            {t(status.overwritten ? labelReplaced : labelUploaded)}
          </span>
        );
      case 'skipped':
        return <span>{t(labelSkipped)}</span>;
      default:
        return <span className={errorText}>{status.message}</span>;
    }
  };

  return (
    <li
      aria-label={file.name}
      className="flex items-start gap-3 border-b border-divider py-2"
      data-status={status.kind}
    >
      <Checkerboard className="size-10 shrink-0">
        {previewUrl ? (
          <img alt="" className="size-full object-contain" src={previewUrl} />
        ) : (
          <InsertDriveFileOutlinedIcon className="text-text-secondary" />
        )}
      </Checkerboard>
      <div className="flex min-w-0 flex-1 flex-col gap-0.5 text-sm">
        <span className="flex gap-2">
          <span className="min-w-0 truncate font-medium text-text-primary">
            {file.name}
          </span>
          <span className="shrink-0 text-text-secondary">
            {formatSize(file.size, locale)}
          </span>
        </span>
        <span className="text-text-secondary">{renderStatus()}</span>
      </div>
      {isRemovable(item) && (
        <IconButton
          ariaLabel={t(labelRemoveFile, { interpolation, name: file.name })}
          onClick={onRemove}
          size="small"
          title={t(labelRemoveFile, { interpolation, name: file.name })}
        >
          <CloseIcon fontSize="small" />
        </IconButton>
      )}
    </li>
  );
};

export default UploadItemRow;
