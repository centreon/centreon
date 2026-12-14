import { CardHeader, Typography } from '@mui/material';

import { useDeepCompare } from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';

import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { useMemo } from 'react';

import { dashboardAtom } from '../../atoms';
import { usePanelHeaderStyles } from './usePanelStyles';

interface PanelHeaderProps {
  id: string;
}

// Title strip of a titled widget. The refresh indicator, the menu and the
// drag handle live in the floating overlay shared with titleless widgets.
const PanelHeader = ({ id }: PanelHeaderProps): JSX.Element | null => {
  const { classes } = usePanelHeaderStyles();

  const dashboard = useAtomValue(dashboardAtom);

  const panel = useMemo(
    () => dashboard.layout.find((dashbordPanel) => equals(dashbordPanel.i, id)),
    useDeepCompare([dashboard.layout])
  );

  return (
    <CardHeader
      classes={{
        content: classes.panelHeaderContent
      }}
      className={classes.panelHeader}
      title={
        <Tooltip
          followCursor={false}
          label={panel?.options?.name}
          placement="top"
        >
          <Typography className={classes.panelTitle}>
            {panel?.options?.name || ''}
          </Typography>
        </Tooltip>
      }
    />
  );
};

export default PanelHeader;
