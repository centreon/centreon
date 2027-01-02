import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import KeyFigure from '../components/KeyFigure';
import { useRollingNumber } from '../hooks/useRollingNumber';
import { useSize } from './hooks/useSize';
import type { Databases } from './models';
import { getGrowth, getStorageParts } from './storage';
import {
  labelConnectionsUsed,
  labelCountOutOfTotal,
  labelExpectedSize,
  labelNewDataPerDay,
  labelTotalSize
} from './translatedLabels';

// a server with fewer connections left may refuse some at the next peak
const highUsage = 0.8;

const Summary = ({
  databases,
  now
}: {
  databases: Databases;
  now: number;
}): ReactElement => {
  const { t } = useTranslation();
  const { toSize } = useSize();
  const { dailySize, expectedSize } = getGrowth(databases, now);
  const total = Object.values(getStorageParts(databases)).reduce(
    (sum, size) => sum + size,
    0
  );
  // the busiest one
  const [server] = [...databases.servers].sort(
    (first, second) =>
      second.connectionCount / second.maxConnectionCount -
      first.connectionCount / first.maxConnectionCount
  );
  const rolling = {
    connections: useRollingNumber(server?.connectionCount ?? null),
    daily: useRollingNumber(dailySize),
    expected: useRollingNumber(expectedSize),
    total: useRollingNumber(total)
  };

  return (
    <dl className="m-0 grid grid-cols-2 gap-4 @3xl:grid-cols-4">
      <KeyFigure label={t(labelTotalSize)} value={toSize(rolling.total)} />
      <KeyFigure label={t(labelNewDataPerDay)} value={toSize(rolling.daily)} />
      <KeyFigure
        label={t(labelExpectedSize)}
        value={toSize(rolling.expected)}
      />
      <KeyFigure
        isProblem={
          !!server &&
          server.connectionCount >= server.maxConnectionCount * highUsage
        }
        label={t(labelConnectionsUsed)}
        value={
          server
            ? t(labelCountOutOfTotal, {
                total: server.maxConnectionCount,
                value: Math.round(rolling.connections ?? 0)
              })
            : '-'
        }
      />
    </dl>
  );
};

export default Summary;
