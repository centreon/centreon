import { Divider, Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  getSquareClasses,
  hostStatusDotClasses,
  staleMarkerClasses
} from './appearanceClasses';
import HandledStateIcons from './HandledStateIcons';
import type { HostAppearance, HostHealth } from './models';
import ServiceBreakdown from './ServiceBreakdown';
import ServiceProblemRow from './ServiceProblemRow';
import { hostStatusLabels } from './statusLabels';
import {
  labelKnownProblem,
  labelMoreProblems,
  labelOpenInResourcesStatus,
  labelServicesInProblem,
  labelStalePoller
} from './translatedLabels';

interface Props {
  appearance: HostAppearance;
  host: HostHealth;
  hasLinks: boolean;
}

const HostTooltip = ({ host, appearance, hasLinks }: Props): ReactElement => {
  const { t } = useTranslation();

  const { services, problems } = host;
  const problemCount =
    services.critical.handled +
    services.critical.unhandled +
    services.warning.handled +
    services.warning.unhandled +
    services.unknown.handled +
    services.unknown.unhandled;

  return (
    <div className="flex w-64 flex-col">
      <header className="flex items-center gap-2 px-3 py-2">
        <span
          aria-hidden
          className={`size-3 shrink-0 rounded-sm border ${getSquareClasses(appearance)}`}
        />
        <Typography
          className="min-w-0 flex-1 truncate font-bold"
          variant="body2"
        >
          {host.name}
        </Typography>
        <HandledStateIcons
          isAcknowledged={host.isAcknowledged}
          isInDowntime={host.isInDowntime}
        />
        <span className="flex shrink-0 items-center gap-1 rounded-full bg-action-hover px-2 py-0.5">
          <span
            aria-hidden
            className={`size-2 rounded-full ${hostStatusDotClasses[host.status]}`}
          />
          <Typography className="font-medium" variant="caption">
            {t(hostStatusLabels[host.status])}
          </Typography>
        </span>
      </header>
      <Divider />
      <div className="flex flex-col gap-3 px-3 py-2">
        <ServiceBreakdown services={services} />
        {problems.length > 0 && (
          <section className="flex flex-col gap-1">
            <Typography className="text-text-secondary" variant="overline">
              {t(labelServicesInProblem)}
            </Typography>
            <ul
              aria-label={t(labelServicesInProblem)}
              className="m-0 flex list-none flex-col gap-0.5 p-0"
            >
              {problems.map((problem) => (
                <ServiceProblemRow key={problem.name} problem={problem} />
              ))}
            </ul>
            {problemCount > problems.length && (
              <Typography className="text-text-secondary" variant="caption">
                {t(labelMoreProblems, {
                  count: problemCount - problems.length
                })}
              </Typography>
            )}
          </section>
        )}
      </div>
      {(appearance.hasHandledProblem || appearance.isStale || hasLinks) && (
        <>
          <Divider />
          <footer className="flex flex-col gap-0.5 px-3 py-1.5">
            {appearance.isStale && (
              <Typography
                className="flex items-center gap-1.5 text-text-primary"
                variant="caption"
              >
                <span
                  aria-hidden
                  className={`shrink-0 ${staleMarkerClasses}`}
                />
                {t(labelStalePoller)}
              </Typography>
            )}
            {appearance.hasHandledProblem && (
              <Typography
                className="flex items-center gap-1.5 text-text-secondary"
                variant="caption"
              >
                <span
                  aria-hidden
                  className="size-2 shrink-0 rounded-full bg-text-secondary"
                />
                {t(labelKnownProblem)}
              </Typography>
            )}
            {hasLinks && (
              <Typography className="text-text-secondary" variant="caption">
                {t(labelOpenInResourcesStatus)}
              </Typography>
            )}
          </footer>
        </>
      )}
    </div>
  );
};

export default HostTooltip;
