import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useReloadQueries } from '../hooks/useReloadQueries';
import { labelRetry } from '../translatedLabels';

interface Props {
  // A request under way, such as the retry: the button waits for it.
  isFetching: boolean;
  label: string;
  // What the button loads again.
  queryKeys: Array<string>;
}

// In place of a listing whose first load failed: nothing to show, and a way
// to try again without reloading the page.
const LoadFailure = ({ isFetching, label, queryKeys }: Props): ReactElement => {
  const { t } = useTranslation();
  const reload = useReloadQueries(queryKeys);

  return (
    <div className="flex flex-col items-center gap-4 py-10" role="alert">
      <p className="m-0 text-base text-text-primary">{t(label)}</p>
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
