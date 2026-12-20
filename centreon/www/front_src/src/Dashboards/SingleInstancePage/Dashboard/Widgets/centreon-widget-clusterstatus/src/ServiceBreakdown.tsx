import { Box, Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { severityDotClasses } from './appearanceClasses';
import type { ServiceCounts, Severity } from './models';
import { severityLabels } from './statusLabels';
import {
  labelHandledCount,
  labelHandledHint,
  labelServices
} from './translatedLabels';

interface Props {
  services: ServiceCounts;
}

interface StatusShare {
  count: number;
  handled: number;
  severity: Severity;
}

const getShares = (services: ServiceCounts): Array<StatusShare> => [
  {
    count: services.critical.handled + services.critical.unhandled,
    handled: services.critical.handled,
    severity: 'critical'
  },
  {
    count: services.warning.handled + services.warning.unhandled,
    handled: services.warning.handled,
    severity: 'warning'
  },
  {
    count: services.unknown.handled + services.unknown.unhandled,
    handled: services.unknown.handled,
    severity: 'unknown'
  },
  { count: services.pending, handled: 0, severity: 'pending' },
  { count: services.ok, handled: 0, severity: 'ok' }
];

// The share of each status as a bar, then the same counts in words.
const ServiceBreakdown = ({ services }: Props): ReactElement => {
  const { t } = useTranslation();

  const shares = getShares(services).filter(({ count }) => count > 0);

  return (
    <section className="flex flex-col gap-1.5">
      <div className="flex items-baseline justify-between gap-2">
        <Typography className="text-text-secondary" variant="overline">
          {t(labelServices)}
        </Typography>
        <Typography className="font-medium tabular-nums" variant="body2">
          {services.total}
        </Typography>
      </div>
      {services.total > 0 && (
        <div
          aria-hidden
          className="flex h-1.5 w-full gap-px overflow-hidden rounded-full bg-action-disabled-background"
        >
          {/* A flex-grow from a runtime count, which no Tailwind utility expresses: MUI's prop, per front ADR-0005. */}
          {shares.map(({ severity, count }) => (
            <Box
              className={severityDotClasses[severity]}
              component="span"
              flexGrow={count}
              key={severity}
            />
          ))}
        </div>
      )}
      <ul
        aria-label={t(labelServices)}
        className="m-0 grid list-none grid-cols-2 gap-x-4 gap-y-0.5 p-0"
      >
        {shares.map(({ severity, count, handled }) => (
          <li className="flex items-center gap-1.5" key={severity}>
            <span
              aria-hidden
              className={`size-2 shrink-0 rounded-full ${severityDotClasses[severity]}`}
            />
            <Typography className="flex-1" variant="caption">
              {t(severityLabels[severity])}
            </Typography>
            <Typography className="font-medium tabular-nums" variant="caption">
              {count}
            </Typography>
            {handled > 0 && (
              <Typography
                className="text-text-secondary"
                title={t(labelHandledHint)}
                variant="caption"
              >
                {t(labelHandledCount, { count: handled })}
              </Typography>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
};

export default ServiceBreakdown;
