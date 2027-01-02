import { Alert } from '@mui/material';

import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelRetry } from '../translatedLabels';

interface Props {
  message: string;
  retry: () => void;
}

const LoadFailure = ({ message, retry }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <Alert
      action={
        <Button onClick={retry} size="small" variant="ghost">
          {t(labelRetry)}
        </Button>
      }
      severity="error"
      variant="outlined"
    >
      {t(message)}
    </Alert>
  );
};

export default LoadFailure;
