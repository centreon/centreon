import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { getHostGroupHostsUrl } from './links';
import { labelShowOtherHosts } from './translatedLabels';

interface Props {
  count: number;
  hostGroup: { id: number; name: string };
  hasLinks: boolean;
}

const MoreHostsLink = ({ count, hostGroup, hasLinks }: Props): ReactElement => {
  const { t } = useTranslation();

  const label = t(labelShowOtherHosts, {
    count,
    // React escapes the attribute: i18next must not escape it too
    interpolation: { escapeValue: false },
    name: hostGroup.name
  });
  const className =
    'flex h-full items-center rounded-sm border border-divider border-dashed px-1 text-text-secondary text-xs no-underline';

  return (
    <li>
      {!hasLinks ? (
        <span aria-label={label} className={className} role="img">
          +{count}
        </span>
      ) : (
        <Link
          aria-label={label}
          className={className}
          rel="noopener noreferrer"
          target="_blank"
          to={getHostGroupHostsUrl(hostGroup)}
        >
          +{count}
        </Link>
      )}
    </li>
  );
};

export default MoreHostsLink;
