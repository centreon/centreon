import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../../hooks/useFormat';
import type { BrokerConnection, BrokerEndpoint } from '../models';
import {
  labelAllEventTypes,
  labelFailover,
  labelLastConnectionAttempt,
  labelLastConnectionSuccess,
  labelMemoryFile,
  labelNo,
  labelNoEventType,
  labelOnePeerRetention,
  labelPeers,
  labelQueueFile,
  labelReadFilters,
  labelStatus,
  labelUnacknowledgedEvents,
  labelWriteFilters,
  labelYes
} from '../translatedLabels';
import StateChip from './StateChip';

interface Props {
  connection: BrokerConnection;
  // for the connection of an endpoint, not for one of its peers
  endpoint?: BrokerEndpoint;
}

const Detail = ({
  children,
  isWide = false,
  label
}: {
  children: ReactNode;
  isWide?: boolean;
  label: string;
}): ReactElement => (
  <div className={isWide ? 'col-span-full' : undefined}>
    <dt className="text-xs text-text-secondary">{label}</dt>
    <dd className="m-0 break-words text-sm">{children}</dd>
  </div>
);

// What to look at once a connection draws the attention.
const Details = ({ connection, endpoint }: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDate, toNumber } = useFormat();

  const toEventTypes = (filters: Array<string>): string => {
    if (filters.length === 0) {
      return t(labelNoEventType);
    }

    return filters.includes('all') ? t(labelAllEventTypes) : filters.join(', ');
  };

  return (
    <dl className="m-0 grid grid-cols-1 gap-x-6 gap-y-3 @xl:grid-cols-2 @4xl:grid-cols-4">
      {connection.status && (
        <Detail label={t(labelStatus)}>{connection.status}</Detail>
      )}
      <Detail label={t(labelLastConnectionAttempt)}>
        {toDate(connection.lastConnectionAttemptAt)}
      </Detail>
      <Detail label={t(labelLastConnectionSuccess)}>
        {toDate(connection.lastConnectionSuccessAt)}
      </Detail>
      <Detail label={t(labelUnacknowledgedEvents)}>
        {toNumber(connection.unacknowledgedEvents)}
      </Detail>
      {endpoint && endpoint.isOnePeerRetention !== null && (
        <Detail label={t(labelOnePeerRetention)}>
          {t(endpoint.isOnePeerRetention ? labelYes : labelNo)}
        </Detail>
      )}
      {endpoint?.failover && (
        <Detail label={t(labelFailover)}>
          <StateChip state={endpoint.failover.state} />
        </Detail>
      )}
      {endpoint && endpoint.peers.length > 0 && (
        <Detail isWide label={t(labelPeers)}>
          {endpoint.peers.join(', ')}
        </Detail>
      )}
      {connection.hasQueueFile && (
        <Detail isWide label={t(labelQueueFile)}>
          {connection.queueFile ?? t(labelYes)}
        </Detail>
      )}
      {connection.memoryFile && (
        <Detail isWide label={t(labelMemoryFile)}>
          {connection.memoryFile}
        </Detail>
      )}
      <Detail isWide label={t(labelReadFilters)}>
        {toEventTypes(connection.readFilters)}
      </Detail>
      <Detail isWide label={t(labelWriteFilters)}>
        {toEventTypes(connection.writeFilters)}
      </Detail>
    </dl>
  );
};

export default Details;
