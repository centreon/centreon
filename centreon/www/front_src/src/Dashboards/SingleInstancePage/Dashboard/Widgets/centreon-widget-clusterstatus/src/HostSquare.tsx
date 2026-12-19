import { Tooltip } from '@centreon/ui/components';

import { memo, type ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { getSquareClasses } from './appearanceClasses';
import HostTooltip from './HostTooltip';
import { getHostUrl } from './links';
import type { HostAppearance, HostHealth } from './models';
import { severityLabels } from './statusLabels';
import {
  labelAffectedServices,
  labelHostSquare,
  labelKnownProblem
} from './translatedLabels';

interface Props {
  appearance: HostAppearance;
  host: HostHealth;
  hasLinks: boolean;
  sizeClassName: string;
}

const HostSquare = ({
  host,
  appearance,
  sizeClassName,
  hasLinks
}: Props): ReactElement => {
  const { t } = useTranslation();

  // The state in words, so that it never relies on the colour alone.
  const label = [
    t(labelHostSquare, {
      // React escapes the attribute: i18next must not escape it too
      interpolation: { escapeValue: false },
      name: host.name,
      severity: t(severityLabels[appearance.severity])
    }),
    host.affectedServices > 0
      ? t(labelAffectedServices, {
          count: host.affectedServices,
          total: host.services.total
        })
      : null,
    appearance.hasHandledProblem ? t(labelKnownProblem) : null
  ]
    .filter(Boolean)
    .join('. ');

  const className = `relative block rounded-sm border border-solid ${sizeClassName} ${getSquareClasses(appearance)} focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-main focus-visible:outline-solid`;

  // A dot rather than a colour: the colour already tells the problems that count.
  const marker = appearance.hasHandledProblem ? (
    <span
      aria-hidden
      className="absolute -top-0.5 -right-0.5 size-2 rounded-full border border-background-paper border-solid bg-text-secondary"
      data-handled-marker
    />
  ) : null;

  return (
    <li
      data-intensity={appearance.intensity}
      data-severity={appearance.severity}
    >
      <Tooltip
        followCursor={false}
        label={
          <HostTooltip
            appearance={appearance}
            hasLinks={hasLinks}
            host={host}
          />
        }
        position="top"
        slotProps={{
          tooltip: {
            className:
              'max-w-none rounded-md border border-divider border-solid bg-background-paper p-0 text-text-primary shadow-lg'
          }
        }}
      >
        {!hasLinks ? (
          <span aria-label={label} className={className} role="img">
            {marker}
          </span>
        ) : (
          <Link
            aria-label={label}
            className={className}
            rel="noopener noreferrer"
            target="_blank"
            to={getHostUrl(host)}
          >
            {marker}
          </Link>
        )}
      </Tooltip>
    </li>
  );
};

// Its props keep their identity while the data does: React Query shares the
// unchanged parts of a refreshed response, and Cluster memoizes the appearances.
export default memo(HostSquare);
