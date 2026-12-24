import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import LoadFailure from '../components/LoadFailure';
import Message from '../components/Message';
import BrokerSection from './Broker/BrokerSection';
import type { useBrokerStatistics } from './hooks/useBrokerStatistics';
import Summary from './Summary/Summary';
import {
  labelCollectionDisabled,
  labelNoBroker,
  labelPollerNotFound,
  labelRefreshFailed,
  labelStatisticsLoadFailed
} from './translatedLabels';

// The brokers of the poller once loaded; while they load, or why they do not
// show.
const Statistics = ({
  data,
  hasFailed,
  isNotFound,
  refetch
}: ReturnType<typeof useBrokerStatistics>): ReactElement => {
  const { t } = useTranslation();

  if (isNotFound) {
    return <Message isAlert message={t(labelPollerNotFound)} />;
  }

  if (hasFailed && data === undefined) {
    return <LoadFailure message={labelStatisticsLoadFailed} retry={refetch} />;
  }

  if (data === undefined) {
    return <LoadingSkeleton className="rounded-lg" height={400} />;
  }

  const { brokers, isCollectionEnabled, isLocal } = data;
  // the brokers of this server do not depend on the collection
  const isRenewed = isLocal || isCollectionEnabled;

  return (
    <>
      {hasFailed && (
        <Alert severity="error" variant="outlined">
          {t(labelRefreshFailed)}
        </Alert>
      )}
      {!isRenewed && (
        <Alert severity="info" variant="outlined">
          {t(labelCollectionDisabled)}
        </Alert>
      )}
      {brokers.length === 0 ? (
        <Message message={t(labelNoBroker)} />
      ) : (
        <>
          <Summary statistics={data} />
          {brokers.map((broker) => (
            <BrokerSection
              broker={broker}
              isRenewed={isRenewed}
              key={broker.name}
            />
          ))}
        </>
      )}
    </>
  );
};

export default Statistics;
