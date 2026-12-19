import { Tooltip } from '@mui/material';

import type { ComponentColumnProps } from '@centreon/ui';

import { Fragment, type ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Curve } from '../models';
import { labelWildcard } from '../translatedLabels';

// Monospace, as the engine matches it, with each `*` wildcard set apart.
const MetricName = ({ isHovered, row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { metricName } = row as unknown as Curve;

  const parts = metricName.split('*');

  return (
    // Greyed out of hover, as the listing's text cells are.
    <span
      className={`truncate font-mono ${isHovered ? '' : 'text-text-secondary'}`}
      title={metricName}
    >
      {parts.map((part, index) => (
        // The parts of one name never move: their position is their identity.
        // biome-ignore lint/suspicious/noArrayIndexKey: see above
        <Fragment key={index}>
          {index > 0 && (
            <Tooltip title={t(labelWildcard)}>
              <span className="rounded-sm bg-primary-light px-0.5 font-bold text-primary-main dark:bg-primary-dark dark:text-text-primary">
                *
              </span>
            </Tooltip>
          )}
          {part}
        </Fragment>
      ))}
    </span>
  );
};

export default MetricName;
