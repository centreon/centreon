import PlaylistPlayIcon from '@mui/icons-material/PlaylistPlay';
import { Button } from '@mui/material';

import { useTranslation } from 'react-i18next';

import { labelPlaylists } from '../../translatedLabels';
import { usePlaylistsNavigation } from './usePlaylistsNavigation';

// Opens the playlists page, when the playlists extension makes it available.
const PlaylistsButton = (): JSX.Element | null => {
  const { t } = useTranslation();
  const { canNavigateToPlaylists, navigateToPlaylists } =
    usePlaylistsNavigation();

  if (!canNavigateToPlaylists) {
    return null;
  }

  return (
    <Button
      className="h-8 rounded-sm border-divider bg-background-paper text-primary-main normal-case hover:border-divider hover:bg-action-hover"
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
