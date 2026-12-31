import ExpandMoreIcon from '@mui/icons-material/ExpandMore';

import { IconButton } from '@centreon/ui/components';

import { type ReactElement, useId, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';
import type { BrokerConnection, BrokerEndpoint } from '../models';
import {
  labelHideDetails,
  labelInput,
  labelOutput,
  labelShowDetails
} from '../translatedLabels';
import Details from './Details';
import StateChip from './StateChip';

interface Props {
  connection: BrokerConnection;
  // for the connection of an endpoint, not for one of its peers
  endpoint?: BrokerEndpoint;
}

const ConnectionRow = ({ connection, endpoint }: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDate, toNumber } = useFormat();
  const detailsId = useId();
  const [isOpen, setIsOpen] = useState(false);
  const { name } = connection;

  return (
    <>
      <tr className="border-0 border-t border-solid border-divider hover:bg-background-widget">
        <th className="py-2 pr-4 text-left font-normal" scope="row">
          <div
            className={`flex items-center gap-2 ${endpoint ? '' : 'pl-8 text-text-secondary'}`}
          >
            <IconButton
              aria-controls={isOpen ? detailsId : undefined}
              aria-expanded={isOpen}
              aria-label={t(isOpen ? labelHideDetails : labelShowDetails, {
                ...unescaped,
                name
              })}
              icon={
                <ExpandMoreIcon
                  className={`transition-transform ${isOpen ? '' : '-rotate-90'}`}
                  fontSize="small"
                />
              }
              onClick={() => setIsOpen(!isOpen)}
              size="small"
              variant="ghost"
            />
            <span className="break-all">{name}</span>
            {endpoint?.direction && (
              <span className="rounded-sm bg-background-widget px-1.5 py-0.5 text-xs text-text-secondary">
                {t(endpoint.direction === 'input' ? labelInput : labelOutput)}
              </span>
            )}
          </div>
        </th>
        <td className="py-2 pr-4">
          <StateChip state={connection.state} />
        </td>
        <td className="py-2 pr-4 text-right tabular-nums">
          {toNumber(connection.eventsPerSecond)}
        </td>
        <td className="py-2 pr-4 text-right tabular-nums">
          {toNumber(connection.queuedEvents)}
        </td>
        <td className="whitespace-nowrap py-2 pr-4 text-right tabular-nums">
          {toDate(connection.lastEventAt)}
        </td>
      </tr>
      {isOpen && (
        <tr id={detailsId}>
          <td className="bg-background-widget p-4" colSpan={5}>
            <Details connection={connection} endpoint={endpoint} />
          </td>
        </tr>
      )}
    </>
  );
};

export default ConnectionRow;
