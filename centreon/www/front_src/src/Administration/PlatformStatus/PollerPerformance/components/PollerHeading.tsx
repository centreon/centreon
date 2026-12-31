import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelVersion } from '../../BrokerStatistics/translatedLabels';
import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';
import type { PollerActivity } from '../models';
import { labelStartedOn } from '../translatedLabels';
import PollerStateChip from './PollerStateChip';

// Which poller it is, and how it is.
const PollerHeading = ({
  poller: { name, startedAt, state, version }
}: {
  poller: PollerActivity;
}): ReactElement => {
  const { t } = useTranslation();
  const { toDate } = useFormat();

  return (
    <div className="flex min-w-0 flex-wrap items-center gap-3">
      <Typography component="h2" variant="h5">
        {name}
      </Typography>
      <PollerStateChip state={state} />
      {version && (
        <span className="text-sm text-text-secondary">
          {t(labelVersion, { ...unescaped, version })}
        </span>
      )}
      {startedAt && (
        <span className="text-sm text-text-secondary">
          {t(labelStartedOn, { ...unescaped, date: toDate(startedAt) })}
        </span>
      )}
    </div>
  );
};

export default PollerHeading;
