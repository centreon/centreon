import PreviousIcon from '@mui/icons-material/ChevronLeft';
import NextIcon from '@mui/icons-material/ChevronRight';
import { Link, Typography } from '@mui/material';

import { SearchField } from '@centreon/ui';
import { IconButton } from '@centreon/ui/components';

import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelConnectionsDown,
  labelCountOutOfTotal,
  labelEventsInQueue,
  labelState
} from '../../BrokerStatistics/translatedLabels';
import {
  labelAverageHostLatency,
  labelAverageServiceLatency
} from '../../EngineStatistics/translatedLabels';
import { useFormat } from '../../hooks/useFormat';
import { labelPoller } from '../../translatedLabels';
import { unescaped } from '../../unescaped';
import { getDestinations } from '../attachments';
import PollerStateChip from '../components/PollerStateChip';
import { getLinkFigures, getSentLinks, hasProblem } from '../health';
import { useSeconds } from '../hooks/useSeconds';
import type { PollerActivity, PollerPerformance } from '../models';
import {
  labelLastAlive,
  labelNextPage,
  labelNoPollerFound,
  labelPollers,
  labelPreviousPage,
  labelRange,
  labelRemoteServer,
  labelSearch,
  labelSearchPoller,
  labelSendsToPoller,
  labelThisServer
} from '../translatedLabels';

interface Props {
  performance: PollerPerformance;
  // all of them unless told
  pollers?: Array<PollerActivity>;
  selectPoller: (id: number) => void;
  selectedPollerId: number | null;
}

const columns = [
  { isNumber: false, label: labelPoller },
  { isNumber: false, label: labelState },
  { isNumber: true, label: labelLastAlive },
  { isNumber: true, label: labelAverageHostLatency },
  { isNumber: true, label: labelAverageServiceLatency },
  { isNumber: true, label: labelConnectionsDown },
  { isNumber: true, label: labelEventsInQueue }
];

const pageSize = 25;
// what reads at a glance needs no search
const minToSearch = 10;

// Every poller, those with a problem first.
const PollersTable = ({
  performance,
  pollers,
  selectPoller,
  selectedPollerId
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDate, toNumber } = useFormat();
  const toSeconds = useSeconds();

  const [search, setSearch] = useState('');
  const [page, setPage] = useState(0);
  const destinations = getDestinations(performance);
  // the remote servers it goes through, which the central is not
  const getRemoteName = (id: number): string =>
    performance.pollers
      .filter(
        (poller) =>
          !poller.isLocal && destinations.get(id)?.includes(String(poller.id))
      )
      .map(({ name }) => name)
      .join(', ');
  const receiverIds = new Set([...destinations.values()].flat());
  const searched = search.trim().toLowerCase();

  const listed = pollers ?? performance.pollers;
  const found = listed
    .filter(({ id, name }) =>
      [name, getRemoteName(id)].some((text) =>
        text.toLowerCase().includes(searched)
      )
    )
    .map((poller) => ({
      figures: getLinkFigures(getSentLinks(performance, poller.id)),
      isProblem: hasProblem(performance, poller),
      poller,
      // the same for all of a group
      remoteName: pollers ? '' : getRemoteName(poller.id)
    }))
    .sort(
      (first, second) =>
        Number(second.isProblem) - Number(first.isProblem) ||
        first.poller.name.localeCompare(second.poller.name)
    );

  // the last one when the pollers found became fewer
  const shownPage = Math.min(
    page,
    Math.max(0, Math.ceil(found.length / pageSize) - 1)
  );
  const start = shownPage * pageSize;
  const shown = found.slice(start, start + pageSize);

  return (
    <section
      aria-label={t(labelPollers)}
      className="flex flex-col gap-2 rounded-lg border border-solid border-divider bg-background-paper p-4"
    >
      <div className="flex flex-wrap items-center justify-between gap-4">
        <Typography component="h2" variant="h6">
          {t(labelPollers)}
        </Typography>
        {listed.length > minToSearch && (
          <div className="w-72">
            <SearchField
              dataTestId={labelSearch}
              fullWidth
              onChange={({ target }) => {
                setSearch(target.value);
                setPage(0);
              }}
              placeholder={t(labelSearchPoller)}
              size="small"
              value={search}
            />
          </div>
        )}
      </div>
      <div className="overflow-x-auto">
        <table className="w-full border-collapse text-sm">
          <thead>
            <tr>
              {columns.map(({ isNumber, label }) => (
                <th
                  className={`py-2 pr-4 align-bottom font-medium text-text-secondary ${isNumber ? 'text-right' : 'text-left'}`}
                  key={label}
                  scope="col"
                >
                  {t(label)}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {shown.map(({ figures, isProblem, poller, remoteName }) => (
              <tr
                aria-current={poller.id === selectedPollerId || undefined}
                className={`border-0 border-t border-solid border-divider hover:bg-background-widget ${poller.id === selectedPollerId ? 'bg-background-widget' : ''}`}
                key={poller.id}
              >
                <th
                  className={`border-0 border-l-4 border-solid min-w-44 py-2 pr-4 pl-3 text-left font-normal ${isProblem ? 'border-l-error-main' : 'border-l-transparent'}`}
                  scope="row"
                >
                  <div className="flex flex-col items-start">
                    <Link
                      component="button"
                      onClick={() => selectPoller(poller.id)}
                      type="button"
                      variant="body2"
                    >
                      {poller.name}
                    </Link>
                    {(poller.version || poller.isLocal || remoteName) && (
                      <span className="flex flex-wrap gap-x-2 text-xs text-text-secondary">
                        {poller.version && <span>{poller.version}</span>}
                        {poller.isLocal && <span>{t(labelThisServer)}</span>}
                        {!poller.isLocal &&
                          receiverIds.has(String(poller.id)) && (
                            <span>{t(labelRemoteServer)}</span>
                          )}
                        {remoteName && (
                          <span>
                            {t(labelSendsToPoller, {
                              ...unescaped,
                              name: remoteName
                            })}
                          </span>
                        )}
                      </span>
                    )}
                  </div>
                </th>
                <td className="py-2 pr-4">
                  <PollerStateChip state={poller.state} />
                </td>
                <td className="whitespace-nowrap py-2 pr-4 text-right tabular-nums">
                  {toDate(poller.lastAliveAt)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toSeconds(poller.hostCheckLatency)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toSeconds(poller.serviceCheckLatency)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {figures.known === 0
                    ? '-'
                    : t(labelCountOutOfTotal, {
                        total: figures.known,
                        value: figures.notEstablished
                      })}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {figures.known === 0 ? '-' : toNumber(figures.queuedEvents)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {found.length === 0 && (
        <p className="m-0 py-4 text-center text-sm text-text-secondary">
          {t(labelNoPollerFound)}
        </p>
      )}
      {found.length > pageSize && (
        <div className="flex items-center justify-end gap-2 text-sm text-text-secondary tabular-nums">
          <span aria-live="polite">
            {t(labelRange, {
              end: start + shown.length,
              start: start + 1,
              total: found.length
            })}
          </span>
          <IconButton
            aria-label={t(labelPreviousPage)}
            disabled={shownPage === 0}
            icon={<PreviousIcon />}
            onClick={() => setPage(shownPage - 1)}
            size="small"
            variant="ghost"
          />
          <IconButton
            aria-label={t(labelNextPage)}
            disabled={start + pageSize >= found.length}
            icon={<NextIcon />}
            onClick={() => setPage(shownPage + 1)}
            size="small"
            variant="ghost"
          />
        </div>
      )}
    </section>
  );
};

export default PollersTable;
