import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { getHostGroupHostsUrl } from './links';
import { labelShowOtherHosts } from './translatedLabels';

interface Props {
  count: number;
  hostGroup: { id: number; name: string };
  isFromPreview?: boolean;
}

// The hosts the limit left out, in Resources Status.
const MoreHostsLink = ({
  count,
  hostGroup,
  isFromPreview
}: Props): ReactElement => {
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
      {isFromPreview ? (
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
