import { Fragment, type ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { BrokerEndpoint } from '../models';
import {
  labelConnection,
  labelEventsInQueue,
  labelEventsPerSecond,
  labelLastEvent,
  labelState
} from '../translatedLabels';
import ConnectionRow from './ConnectionRow';

const columns = [
  { isNumber: false, label: labelConnection },
  { isNumber: false, label: labelState },
  { isNumber: true, label: labelEventsPerSecond },
  { isNumber: true, label: labelEventsInQueue },
  { isNumber: true, label: labelLastEvent }
];

// The connections of a broker; under one that listens, those of its peers.
const Connections = ({
  endpoints
}: {
  endpoints: Array<BrokerEndpoint>;
}): ReactElement => {
  const { t } = useTranslation();

  return (
    <div className="overflow-x-auto">
      <table className="w-full border-collapse text-sm">
        <thead>
          <tr>
            {columns.map(({ isNumber, label }) => (
              <th
                className={`whitespace-nowrap py-2 pr-4 font-medium text-text-secondary ${isNumber ? 'text-right' : 'text-left'}`}
                key={label}
                scope="col"
              >
                {t(label)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {endpoints.map((endpoint) => (
            <Fragment key={endpoint.connection.name}>
              <ConnectionRow
                connection={endpoint.connection}
                endpoint={endpoint}
              />
              {endpoint.clients.map((client) => (
                <ConnectionRow connection={client} key={client.name} />
              ))}
            </Fragment>
          ))}
        </tbody>
      </table>
    </div>
  );
};

export default Connections;
