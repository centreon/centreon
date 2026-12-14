// @ts-nocheck
// TODO: re-enable type-check after fixing this file
/* eslint-disable react/no-array-index-key */

import { DataTable } from '@centreon/ui/components';

import { ReactElement } from 'react';

import { useStyles } from './DashboardsOverview.styles';

const tiles = [0, 1, 2, 3, 4];

const DashboardsOverviewSkeleton = (): ReactElement => {
  const { classes } = useStyles();

  return (
    <div className={classes.container}>
      <DataTable variant="grid">
        {tiles.map((tile) => (
          <DataTable.ItemSkeleton key={`tile-${tile}`} />
        ))}
      </DataTable>
    </div>
  );
};

export { DashboardsOverviewSkeleton };
