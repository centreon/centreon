import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { clusterStateDotClasses } from './appearanceClasses';
import type { ClusterState } from './models';
import { clusterStateLabels } from './statusLabels';
import { labelClusterState } from './translatedLabels';

const ClusterStateBadge = ({
  state
}: {
  state: ClusterState;
}): ReactElement => {
  const { t } = useTranslation();

  return (
    <span
      className="inline-flex shrink-0 items-center gap-1"
      title={t(labelClusterState, { state: t(clusterStateLabels[state]) })}
    >
      <span
        aria-hidden
        className={`size-2 rounded-full ${clusterStateDotClasses[state]}`}
      />
      <Typography variant="caption">{t(clusterStateLabels[state])}</Typography>
    </span>
  );
};

export default ClusterStateBadge;
