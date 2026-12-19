import ContentCopyIcon from '@mui/icons-material/ContentCopy';
import { Typography } from '@mui/material';

import { useCopyToClipboard, useSnackbar } from '@centreon/ui';
import { CollapsibleItem, IconButton } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelCopyTheErrorDetails,
  labelErrorDetailsCopied,
  labelFailedToCopyTheErrorDetails,
  labelTechnicalDetails
} from './translatedLabels';

interface Props {
  details: string;
}

// The error message, collapsed by default, for a bug report.
const ErrorDetails = ({ details }: Props): ReactElement => {
  const { t } = useTranslation();
  const { showErrorMessage } = useSnackbar();
  const { copy } = useCopyToClipboard({
    errorMessage: t(labelFailedToCopyTheErrorDetails),
    successMessage: t(labelErrorDetailsCopied)
  });

  const copyDetails = (): void => {
    copy(details).catch(() =>
      showErrorMessage(t(labelFailedToCopyTheErrorDetails))
    );
  };

  return (
    <div className="w-full max-w-2xl text-left">
      <CollapsibleItem title={t(labelTechnicalDetails)}>
        <div className="flex items-start gap-2">
          <Typography
            className="m-0 flex-1 break-all whitespace-pre-wrap font-mono"
            component="pre"
            variant="body2"
          >
            {details}
          </Typography>
          <IconButton
            aria-label={t(labelCopyTheErrorDetails)}
            icon={<ContentCopyIcon fontSize="small" />}
            onClick={copyDetails}
            size="small"
            variant="ghost"
          />
        </div>
      </CollapsibleItem>
    </div>
  );
};

export default ErrorDetails;
