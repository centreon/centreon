import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';
import Card from '../Card';
import { useSize } from '../hooks/useSize';
import type { DatabaseServer } from '../models';
import {
  labelConfiguration,
  labelConnections,
  labelCountOutOfTotal,
  labelDatabaseServer,
  labelHighestConnections,
  labelMemory,
  labelMemorySize,
  labelRunningSince
} from '../translatedLabels';
import Meter from './Meter';

const highUsage = 0.8;

const ServerCard = ({ server }: { server: DatabaseServer }): ReactElement => {
  const { t } = useTranslation();
  const { toDate } = useFormat();
  const { toPercentage, toSize } = useSize();
  const connectionShare = server.connectionCount / server.maxConnectionCount;
  const isForConfigurationOnly =
    server.roles.length === 1 && server.roles[0] === 'configuration';
  const title = isForConfigurationOnly
    ? `${t(labelDatabaseServer)} (${t(labelConfiguration)})`
    : t(labelDatabaseServer);

  return (
    <Card title={title}>
      <div>
        <p className="m-0 text-2xl font-medium">
          {server.engine} {server.version}
        </p>
        <p className="m-0 text-sm text-text-secondary">
          {t(labelRunningSince, {
            ...unescaped,
            date: toDate(server.startedAt)
          })}
        </p>
      </div>
      <div className="flex flex-col gap-1">
        <div className="flex justify-between gap-2">
          <span>{t(labelConnections)}</span>
          <span className="tabular-nums">
            {t(labelCountOutOfTotal, {
              total: server.maxConnectionCount,
              value: server.connectionCount
            })}
          </span>
        </div>
        <Meter isHigh={connectionShare >= highUsage} share={connectionShare} />
        <span className="text-sm text-text-secondary">
          {t(labelHighestConnections, {
            highest: server.highestConnectionCount
          })}
        </span>
      </div>
      <div className="flex flex-col gap-1">
        <div className="flex justify-between gap-2">
          <span>{t(labelMemory)}</span>
          <span className="tabular-nums">
            {server.memoryHitRate === null
              ? '-'
              : toPercentage(
                  Math.floor(server.memoryHitRate * 10000) / 10000,
                  2
                )}
          </span>
        </div>
        <Meter share={server.memoryHitRate ?? 0} />
        <span className="text-sm text-text-secondary">
          {t(labelMemorySize, { size: toSize(server.memorySize) })}
        </span>
      </div>
    </Card>
  );
};

export default ServerCard;
