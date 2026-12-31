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
import { getNotice } from './getNotice';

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
  const nodesById = new Map(nodes.map((node) => [node.id, node]));
  const renderNode = (id: string): ReactElement => {
    const node = nodesById.get(id);
    const notice = node ? getNotice(node) : null;

    return (
      <td>
        {node?.name}
        {notice && <p>{t(notice)}</p>}
      </td>
    );
  };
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
              {renderNode(link.source)}
              {renderNode(link.target)}
              <td>
                <StateChip state={link.state} />
              </td>
              <td>{toFigure(link.eventsPerSecond)}</td>
              <td>{toFigure(link.queuedEvents)}</td>
              <td>
                {link.isEncrypted === null
                  ? '-'
                  : t(link.isEncrypted ? labelYes : labelNo)}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
};

export default LinksTable;
