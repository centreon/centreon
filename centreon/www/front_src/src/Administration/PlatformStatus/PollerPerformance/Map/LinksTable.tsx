import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import StateChip from '../../BrokerStatistics/Broker/StateChip';
import {
  labelEventsInQueue,
  labelEventsPerSecond,
  labelNo,
  labelState,
  labelYes
} from '../../BrokerStatistics/translatedLabels';
import { useFormat } from '../../hooks/useFormat';
import type { DataFlow } from '../models';
import {
  labelDataFlow,
  labelDestination,
  labelEncrypted,
  labelSource
} from '../translatedLabels';

const columns = [
  labelSource,
  labelDestination,
  labelState,
  labelEventsPerSecond,
  labelEventsInQueue,
  labelEncrypted
];

// The map in words, for those who do not see it.
const LinksTable = ({ links, nodes }: DataFlow): ReactElement => {
  const { t } = useTranslation();
  const { toNumber } = useFormat();
  const names = new Map(nodes.map(({ id, name }) => [id, name]));
  const toFigure = (value: number | null): string =>
    value === null ? '-' : toNumber(value);

  return (
    <div className="sr-only">
      <table>
        <caption>{t(labelDataFlow)}</caption>
        <thead>
          <tr>
            {columns.map((label) => (
              <th key={label} scope="col">
                {t(label)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {links.map((link) => (
            <tr key={`${link.source}-${link.target}-${link.name}`}>
              <td>{names.get(link.source)}</td>
              <td>{names.get(link.target)}</td>
              <td>
                <StateChip state={link.state} />
              </td>
              <td>{toFigure(link.eventsPerSecond)}</td>
              <td>{toFigure(link.queuedEvents)}</td>
              <td>{t(link.isEncrypted ? labelYes : labelNo)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
};

export default LinksTable;
