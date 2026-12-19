import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useReloadSessions } from '../hooks/useReloadSessions';
import { labelRetry, labelSessionsLoadFailed } from '../translatedLabels';

interface Props {
  // The retry under way: the button waits for it.
  isFetching: boolean;
}

// In place of the listing whose first load failed.
const LoadFailure = ({ isFetching }: Props): ReactElement => {
  const { t } = useTranslation();
  const reload = useReloadSessions();

  return (
    <div className="flex flex-col items-center gap-4 py-10" role="alert">
      <p className="m-0 text-base text-text-primary">
        {t(labelSessionsLoadFailed)}
      </p>
      <Button
        disabled={isFetching}
        onClick={reload}
        size="small"
        variant="secondary"
      >
        {t(labelRetry)}
      </Button>
    </div>
  );
};

export default LoadFailure;
