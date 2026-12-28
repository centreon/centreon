import { useIsFetching, useQueryClient } from '@tanstack/react-query';
import { equals, isEmpty } from 'ramda';

import useRefreshWebPageWidget from './useRefreshWebPageWidget';

interface Props {
  id: string;
  name?: string;
  path?: string;
  setRefreshCount?: (id: string) => void;
}

interface RefreshWidget {
  canRefresh: boolean;
  isFetching: boolean;
  isWebPageWidget: boolean;
  refresh: () => void;
}

const useRefreshWidget = ({
  id,
  name,
  path,
  setRefreshCount
}: Props): RefreshWidget => {
  const refreshWebPage = useRefreshWebPageWidget(id);
  const isWebPageWidget = equals(name, 'centreon-widget-webpage');

  // The queries of the widget: it can be refreshed once it has some, and not
  // again while they are fetching.
  const queryKey = [`${path}_${id}`];
  const queryClient = useQueryClient();
  const isFetching = useIsFetching({ queryKey }) > 0;
  const hasQueries = !isEmpty(queryClient.getQueriesData({ queryKey }));

  const refresh = (): void => {
    if (isWebPageWidget) {
      refreshWebPage();

      return;
    }

    setRefreshCount?.(id);
  };

  return {
    canRefresh: isWebPageWidget || (!!setRefreshCount && hasQueries),
    isFetching,
    isWebPageWidget,
    refresh
  };
};

export default useRefreshWidget;
