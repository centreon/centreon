import { Tooltip } from '@centreon/ui/components';

import { memo, type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { getSquareClasses, staleMarkerClasses } from './appearanceClasses';
import HostTooltip from './HostTooltip';
import { getHostAppearance } from './health';
import { getHostUrl } from './links';
import type { HostHealth } from './models';
import { hostStatusLabels, severityLabels } from './statusLabels';
import {
  labelAcknowledged,
  labelAffectedServices,
  labelHandledHostSquare,
  labelHostSquare,
  labelInDowntime,
  labelKnownProblem,
  labelStalePoller
} from './translatedLabels';

interface Props {
  host: HostHealth;
  hasLinks: boolean;
  sizeClassName: string;
}

const HostSquare = ({ host, sizeClassName, hasLinks }: Props): ReactElement => {
  const { t } = useTranslation();

  const appearance = useMemo(() => getHostAppearance(host), [host]);

  const { handledLook } = appearance;

  // The state in words, so that it never relies on the colour alone.
  const label = [
    handledLook
      ? t(labelHandledHostSquare, {
          handled: t(
            handledLook === 'downtime' ? labelInDowntime : labelAcknowledged
          ),
          // React escapes the attribute: i18next must not escape it too
          interpolation: { escapeValue: false },
          name: host.name,
          status: t(hostStatusLabels[host.status])
        })
      : t(labelHostSquare, {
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
    appearance.hasHandledProblem && !handledLook ? t(labelKnownProblem) : null,
    appearance.isStale ? t(labelStalePoller) : null
  ]
    .filter(Boolean)
    .join('. ');

  const className = `relative block rounded-sm border ${sizeClassName} ${getSquareClasses(appearance)} focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-main focus-visible:outline-solid`;

  // A dot rather than a colour: the colour already tells the problems that
  // count. A host shown as handled says it with its colour.
  const marker =
    appearance.hasHandledProblem && !handledLook ? (
      <span
        aria-hidden
        className="absolute -top-0.5 -right-0.5 size-2 rounded-full border border-background-paper border-solid bg-text-secondary"
        data-handled-marker
      />
    ) : null;
  const staleMarker = appearance.isStale ? (
    <span
      aria-hidden
      className={`absolute -bottom-0.5 -left-0.5 ${staleMarkerClasses}`}
      data-stale-marker
    />
  ) : null;

  return (
    <li
      data-handled={handledLook ?? undefined}
      data-intensity={appearance.intensity}
      data-severity={appearance.severity}
      data-stale={appearance.isStale}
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
            {staleMarker}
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
            {staleMarker}
          </Link>
        )}
      </Tooltip>
    </li>
  );
};

// Re-renders only when its own host changes: a refetch of the same query keeps
// the unchanged hosts of the response, and the appearance is memoized per host.
export default memo(HostSquare);
