import {
  type FeatureFlags,
  featureFlagsDerivedAtom,
  federatedModulesAtom
} from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { equals, flatten, isNil } from 'ramda';
import { useNavigate } from 'react-router';

import useNavigation from '../../../Navigation/useNavigation';
import { DashboardLayout } from '../../models';

export const playlistsRoute = `/home/dashboards/${DashboardLayout.Playlist}`;

interface UsePlaylistsNavigationState {
  canNavigateToPlaylists: boolean;
  navigateToPlaylists: () => void;
}

// The playlists page comes from an extension: it can be reached only when an
// installed module serves it, its feature flag is on and the user may see it.
export const usePlaylistsNavigation = (): UsePlaylistsNavigationState => {
  const federatedModules = useAtomValue(federatedModulesAtom);
  const featureFlags = useAtomValue(featureFlagsDerivedAtom);
  const { allowedPages } = useNavigation();
  const navigate = useNavigate();

  const isServed = (federatedModules || []).some(({ federatedPages }) =>
    (federatedPages || []).some(
      ({ route, featureFlag }) =>
        equals(route, playlistsRoute) &&
        (isNil(featureFlag) ||
          Boolean(featureFlags?.[featureFlag as keyof FeatureFlags]))
    )
  );

  const isAllowed = flatten(allowedPages || []).some((allowedPage) =>
    playlistsRoute.includes(allowedPage)
  );

  return {
    canNavigateToPlaylists: isServed && isAllowed,
    navigateToPlaylists: (): void => {
      navigate(playlistsRoute);
    }
  };
};
