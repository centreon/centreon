import { Typography } from '@mui/material';

import { useIsFetching, useQueryClient } from '@tanstack/react-query';
import { isEmpty } from 'ramda';

import { useLastRefresh } from '../../hooks/useLastRefresh';
import { usePanelHeaderStyles } from './usePanelStyles';

interface Props {
  id: string;
  path?: string;
}

// Time since the widget data was last fetched, in the floating overlay of
// the widget. Refreshing is done from the widget menu.
const PanelLastRefresh = ({ id, path }: Props): JSX.Element | null => {
  const { classes } = usePanelHeaderStyles();

  const widgetPrefixQuery = `${path}_${id}`;

  const queryClient = useQueryClient();
  const isFetching = useIsFetching({ queryKey: [widgetPrefixQuery] });

  const { labelLastRefresh } = useLastRefresh(isFetching);

  const hasQueryData = !isEmpty(
    queryClient.getQueriesData({
      queryKey: [widgetPrefixQuery]
    })
  );

  if (!hasQueryData) {
    return null;
  }

  return (
    <Typography className={classes.panelLastRefresh}>
      {labelLastRefresh}
    </Typography>
  );
};

export default PanelLastRefresh;
