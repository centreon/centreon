import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import KeyFigure from '../../components/KeyFigure';
import { useFormat } from '../../hooks/useFormat';
import { getFigures } from '../connections';
import type { BrokerStatistics } from '../models';
import {
  labelBrokersRunning,
  labelConnectionsDown,
  labelCountOutOfTotal,
  labelEventsInQueue,
  labelEventsPerSecond
} from '../translatedLabels';

// Whether everything is fine, before looking at any broker.
const Summary = ({
  statistics
}: {
  statistics: BrokerStatistics;
}): ReactElement => {
  const { t } = useTranslation();
  const { toNumber } = useFormat();
  const figures = getFigures(statistics);

  return (
    <dl className="m-0 grid grid-cols-2 gap-4 @3xl:grid-cols-4">
      <KeyFigure
        isProblem={figures.brokersThatAnswer < figures.brokers}
        label={t(labelBrokersRunning)}
        value={t(labelCountOutOfTotal, {
          total: figures.brokers,
          value: figures.brokersThatAnswer
        })}
      />
      <KeyFigure
        isProblem={figures.connectionsDown > 0}
        label={t(labelConnectionsDown)}
        value={t(labelCountOutOfTotal, {
          total: figures.connections,
          value: figures.connectionsDown
        })}
      />
      <KeyFigure
        label={t(labelEventsInQueue)}
        value={toNumber(figures.queuedEvents)}
      />
      <KeyFigure
        label={t(labelEventsPerSecond)}
        value={toNumber(figures.eventsPerSecond)}
      />
    </dl>
  );
};

export default Summary;
