import { Typography } from '@mui/material';

import { useTranslation } from 'react-i18next';

import { useDashboardsPageStyles } from '../../DashboardsPage.styles';
import { labelDashboards, labelPlaylists } from '../../translatedLabels';
import { usePlaylistsNavigation } from './usePlaylistsNavigation';

// The library title. With the playlists extension, tabs switch between the
// dashboards and the playlists.
const DashboardsTitle = (): JSX.Element => {
  const { t } = useTranslation();
  const { classes, cx } = useDashboardsPageStyles();
  const { canNavigateToPlaylists, navigateToPlaylists } =
    usePlaylistsNavigation();

  if (!canNavigateToPlaylists) {
    return (
      <Typography
        aria-label="page header title"
        className={classes.titleText}
        variant="h1"
      >
        {t(labelDashboards)}
      </Typography>
    );
  }

  return (
    <div aria-label="page header title" className={classes.tabs} role="tablist">
      <button
        aria-selected
        className={cx(classes.tab, classes.tabActive)}
        role="tab"
        type="button"
      >
        {t(labelDashboards)}
      </button>
      <button
        aria-selected={false}
        className={classes.tab}
        onClick={navigateToPlaylists}
        role="tab"
        type="button"
      >
        {t(labelPlaylists)}
      </button>
    </div>
  );
};

export default DashboardsTitle;
