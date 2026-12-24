import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelRetry } from '../translatedLabels';
import Message from './Message';

// Tells that a part of a report failed to load, and offers to load it again.
const LoadFailure = ({
  message,
  retry
}: {
  message: string;
  retry: () => void;
}): ReactElement => {
  const { t } = useTranslation();

  return (
    <Message isAlert message={t(message)}>
      <Button onClick={retry} size="small" variant="secondary">
        {t(labelRetry)}
      </Button>
    </Message>
  );
};

export default LoadFailure;
