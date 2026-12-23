import { Typography } from '@mui/material';

import { useIsFetching, useQueryClient } from '@tanstack/react-query';
import { isEmpty } from 'ramda';

import { useLastRefresh } from '../../hooks/useLastRefresh';

interface Props {
  id: string;
  path?: string;
}

// Time since the widget data was last fetched, in the floating overlay of
// the widget.
const PanelLastRefresh = ({ id, path }: Props): JSX.Element | null => {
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
    <Typography className="whitespace-nowrap text-text-secondary text-xs">
      {labelLastRefresh}
    </Typography>
  );
};

export default PanelLastRefresh;
