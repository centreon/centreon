import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { HostAppearance, HostHealth, ProblemCount } from './models';
import { hostStatusLabels, severityLabels } from './statusLabels';
import {
  labelAcknowledged,
  labelCritical,
  labelHostStatus,
  labelInDowntime,
  labelKnownProblem,
  labelMoreProblems,
  labelOk,
  labelPending,
  labelServiceCount,
  labelServiceProblem,
  labelServicesInProblem,
  labelStatusCount,
  labelStatusCountWithHandled,
  labelUnknown,
  labelWarning
} from './translatedLabels';

interface Props {
  appearance: HostAppearance;
  host: HostHealth;
}

const HostTooltip = ({ host, appearance }: Props): ReactElement => {
  const { t } = useTranslation();

  const { services, problems } = host;
  const problemCount =
    services.critical.handled +
    services.critical.unhandled +
    services.warning.handled +
    services.warning.unhandled +
    services.unknown.handled +
    services.unknown.unhandled;

  const formatProblemCount = (
    status: string,
    { handled, unhandled }: ProblemCount
  ): string =>
    handled > 0
      ? t(labelStatusCountWithHandled, {
          count: handled + unhandled,
          handled,
          status: t(status)
        })
      : t(labelStatusCount, { count: unhandled, status: t(status) });

  const hostStates = [
    t(hostStatusLabels[host.status]),
    host.isAcknowledged ? t(labelAcknowledged) : null,
    host.isInDowntime ? t(labelInDowntime) : null
  ].filter(Boolean);

  return (
    <div className="flex flex-col gap-1">
      <Typography className="font-bold" variant="body2">
        {host.name}
      </Typography>
      <Typography variant="caption">
        {t(labelHostStatus, { status: hostStates.join(', ') })}
      </Typography>
      <Typography variant="caption">
        {t(labelServiceCount, { count: services.total })}
      </Typography>
      <ul className="m-0 pl-4">
        <li>
          <Typography variant="caption">
            {formatProblemCount(labelCritical, services.critical)}
          </Typography>
        </li>
        <li>
          <Typography variant="caption">
            {formatProblemCount(labelWarning, services.warning)}
          </Typography>
        </li>
        <li>
          <Typography variant="caption">
            {formatProblemCount(labelUnknown, services.unknown)}
          </Typography>
        </li>
        <li>
          <Typography variant="caption">
            {t(labelStatusCount, {
              count: services.pending,
              status: t(labelPending)
            })}
          </Typography>
        </li>
        <li>
          <Typography variant="caption">
            {t(labelStatusCount, { count: services.ok, status: t(labelOk) })}
          </Typography>
        </li>
      </ul>
      {problems.length > 0 && (
        <>
          <Typography className="font-bold" variant="caption">
            {t(labelServicesInProblem)}
          </Typography>
          <ul className="m-0 pl-4">
            {problems.map((problem) => (
              <li key={problem.name}>
                <Typography variant="caption">
                  {t(labelServiceProblem, {
                    // React escapes the text: i18next must not escape it too
                    interpolation: { escapeValue: false },
                    name: problem.name,
                    status: [
                      t(severityLabels[problem.status]),
                      problem.isAcknowledged ? t(labelAcknowledged) : null,
                      problem.isInDowntime ? t(labelInDowntime) : null
                    ]
                      .filter(Boolean)
                      .join(', ')
                  })}
                </Typography>
              </li>
            ))}
          </ul>
          {problemCount > problems.length && (
            <Typography variant="caption">
              {t(labelMoreProblems, { count: problemCount - problems.length })}
            </Typography>
          )}
        </>
      )}
      {appearance.hasHandledProblem && (
        <Typography variant="caption">{t(labelKnownProblem)}</Typography>
      )}
    </div>
  );
};

export default HostTooltip;
