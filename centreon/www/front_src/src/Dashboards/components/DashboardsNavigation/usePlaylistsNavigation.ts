import {
  type FeatureFlags,
  featureFlagsDerivedAtom,
  federatedModulesAtom
} from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { equals, isNil } from 'ramda';
import { useNavigate } from 'react-router';

import { useIsPageAllowed } from '../../../Configuration/useIsPageAllowed';
import { DashboardLayout } from '../../models';

export const playlistsRoute = `/home/dashboards/${DashboardLayout.Playlist}`;

// The menu entry that grants the playlists page, as it does the dashboards.
const dashboardsMenuRoute = '/home/dashboards';

interface UsePlaylistsNavigationState {
  canNavigateToPlaylists: boolean;
  navigateToPlaylists: () => void;
}

// The playlists page comes from an extension: it can be reached only when an
// installed module serves it, its feature flag is on and the user is allowed
// the dashboards menu entry, which the platform defines for both pages.
export const usePlaylistsNavigation = (): UsePlaylistsNavigationState => {
  const federatedModules = useAtomValue(federatedModulesAtom);
  const featureFlags = useAtomValue(featureFlagsDerivedAtom);
  const isAllowed = useIsPageAllowed(dashboardsMenuRoute);
  const navigate = useNavigate();

  const isServed = (federatedModules || []).some(({ federatedPages }) =>
    (federatedPages || []).some(
      ({ route, featureFlag }) =>
        equals(route, playlistsRoute) &&
        (isNil(featureFlag) ||
          Boolean(featureFlags?.[featureFlag as keyof FeatureFlags]))
    )
  );

  return {
    canNavigateToPlaylists: isServed && isAllowed,
    navigateToPlaylists: (): void => {
      navigate(playlistsRoute);
    }
  };
};
