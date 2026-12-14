import { ButtonBase, Typography } from '@mui/material';

import { Tooltip } from '@centreon/ui/components';

import { useIsFetching, useQueryClient } from '@tanstack/react-query';
import { isEmpty } from 'ramda';
import { useTranslation } from 'react-i18next';

import { useLastRefresh } from '../../hooks/useLastRefresh';
import { labelRefresh } from '../../translatedLabels';
import { usePanelHeaderStyles } from './usePanelStyles';

interface Props {
  id: string;
  path?: string;
  setRefreshCount?: (id: string) => void;
}

// Time since the widget data was last fetched, in the floating overlay of
// every widget. A click refreshes the widget.
const PanelLastRefresh = ({
  id,
  path,
  setRefreshCount
}: Props): JSX.Element | null => {
  const { classes, cx } = usePanelHeaderStyles();
  const { t } = useTranslation();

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

  // Plain text where the widget cannot be refreshed (public pages) or while
  // it is.
  if (!setRefreshCount || isFetching) {
    return (
      <Typography className={classes.panelLastRefresh}>
        {labelLastRefresh}
      </Typography>
    );
  }

  return (
    <Tooltip followCursor={false} label={t(labelRefresh)} placement="top">
      <ButtonBase
        className={cx(classes.panelLastRefresh, classes.panelLastRefreshButton)}
        onClick={() => setRefreshCount(id)}
      >
        {labelLastRefresh}
      </ButtonBase>
    </Tooltip>
  );
};

export default PanelLastRefresh;
