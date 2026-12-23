import PlaylistPlayIcon from '@mui/icons-material/PlaylistPlay';
import { Button } from '@mui/material';

import { useTranslation } from 'react-i18next';

import { useDashboardsPageStyles } from '../../DashboardsPage.styles';
import { labelPlaylists } from '../../translatedLabels';
import { usePlaylistsNavigation } from './usePlaylistsNavigation';

// Opens the playlists page, when the playlists extension makes it available.
const PlaylistsButton = (): JSX.Element | null => {
  const { t } = useTranslation();
  const { classes } = useDashboardsPageStyles();
  const { canNavigateToPlaylists, navigateToPlaylists } =
    usePlaylistsNavigation();

  if (!canNavigateToPlaylists) {
    return null;
  }

  return (
    <Button
      className={classes.headerButton}
      onClick={navigateToPlaylists}
      size="small"
      startIcon={<PlaylistPlayIcon fontSize="small" />}
      variant="outlined"
    >
      {t(labelPlaylists)}
    </Button>
  );
};

export default PlaylistsButton;
