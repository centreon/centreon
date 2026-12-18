import DvrIcon from '@mui/icons-material/Dvr';
import MoreHorizIcon from '@mui/icons-material/MoreHoriz';

import { IconButton } from '@centreon/ui';

import { useIsFetching, useQueryClient } from '@tanstack/react-query';
import { useAtom, useSetAtom } from 'jotai';
import { equals, isEmpty } from 'ramda';
import { type MouseEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useHref } from 'react-router';

import { duplicatePanelDerivedAtom, isEditingAtom } from '../../atoms';
import useResetDashboardFromSavedState from '../../hooks/useResetDashboardFromSavedState';
import {
  labelMoreActions,
  labelResourcesStatus,
  labelSeeMore
} from '../../translatedLabels';
import MorePanelActions from './MorePanelActions';
import { ExpandableData } from './models';
import useRefreshWebPageWidget from './useRefreshWebPageWidget';

interface Props {
  changeViewMode?: () => void;
  expandableData?: ExpandableData;
  id: string;
  linkToResourceStatus?: string;
  name?: string;
  pageType?: string | null;
  path?: string;
  setRefreshCount?: (id: string) => void;
}

// The "more actions" menu of a widget, shown in the floating overlay whether
// the widget has a title or not.
const PanelMoreActionsButton = ({
  id,
  expandableData,
  linkToResourceStatus,
  changeViewMode,
  name,
  pageType,
  path,
  setRefreshCount
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const [moreActionsOpen, setMoreActionsOpen] = useState<HTMLElement | null>(
    null
  );

  const duplicatePanel = useSetAtom(duplicatePanelDerivedAtom);
  const [isEditing, setIsEditing] = useAtom(isEditingAtom);
  const resetDashboardFromSavedState = useResetDashboardFromSavedState();

  const duplicate = (event: MouseEvent): void => {
    event.preventDefault();
    if (!isEditing) {
      resetDashboardFromSavedState();
    }
    setIsEditing(() => true);
    duplicatePanel(id);
  };

  const openMoreActions = (event: MouseEvent<HTMLElement>): void =>
    setMoreActionsOpen(event.currentTarget);
  const closeMoreActions = (): void => setMoreActionsOpen(null);

  const page = t(pageType || labelResourcesStatus);

  // Only links inside the app: a path from its root, not "//host" nor a
  // URL with a scheme.
  const isAppLink = /^\/(?![/\\])/.test(linkToResourceStatus ?? '');

  // With the base path of the app, as a router link would have it.
  const resourceStatusHref = useHref(
    isAppLink ? (linkToResourceStatus as string) : ''
  );

  const openResourceStatus = (): void => {
    changeViewMode?.();
    window.open(resourceStatusHref, '_blank', 'noopener,noreferrer');
    closeMoreActions();
  };

  const resourceStatusAction = isAppLink
    ? {
        Icon: DvrIcon,
        label: t(labelSeeMore, { page }),
        onClick: openResourceStatus
      }
    : undefined;

  const refreshWebPage = useRefreshWebPageWidget(id);
  const isWebPageWidget = equals(name, 'centreon-widget-webpage');

  // The queries of the widget: it can be refreshed once it has some, and not
  // again while they are fetching.
  const widgetPrefixQuery = `${path}_${id}`;
  const queryClient = useQueryClient();
  const isFetching = useIsFetching({ queryKey: [widgetPrefixQuery] });
  const hasQueries = !isEmpty(
    queryClient.getQueriesData({ queryKey: [widgetPrefixQuery] })
  );
  const canRefresh = isWebPageWidget || (!!setRefreshCount && hasQueries);

  const refresh = (): void => {
    if (isWebPageWidget) {
      refreshWebPage();

      return;
    }

    setRefreshCount?.(id);
  };

  return (
    <>
      <IconButton
        ariaLabel={t(labelMoreActions) as string}
        onClick={openMoreActions}
        title={t(labelMoreActions) as string}
      >
        <MoreHorizIcon fontSize="small" />
      </IconButton>
      <MorePanelActions
        anchor={moreActionsOpen}
        close={closeMoreActions}
        duplicate={duplicate}
        expandableData={expandableData}
        id={id}
        isRefreshing={!isWebPageWidget && isFetching > 0}
        onRefresh={canRefresh ? refresh : undefined}
        resourceStatusAction={resourceStatusAction}
      />
    </>
  );
};

export default PanelMoreActionsButton;
