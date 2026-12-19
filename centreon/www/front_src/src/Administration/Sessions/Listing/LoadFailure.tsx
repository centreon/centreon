import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useReloadSessions } from '../hooks/useReloadSessions';
import { labelRetry, labelSessionsLoadFailed } from '../translatedLabels';

interface Props {
  // A retry is under way: a second one would only repeat it.
  isFetching: boolean;
}

// Shown instead of the listing when the first load failed: there are no rows
// to keep.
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
