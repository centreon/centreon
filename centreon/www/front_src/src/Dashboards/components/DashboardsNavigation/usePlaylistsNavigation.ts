import { useFetchQuery } from '@centreon/ui';
import {
  type FeatureFlags,
  featureFlagsDerivedAtom,
  federatedModulesAtom
} from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { equals, isNil } from 'ramda';
import { useNavigate } from 'react-router';

import { useIsPageAllowed } from '../../../Configuration/useIsPageAllowed';
import { licenseDecoder } from '../../api/decoders';
import type { License } from '../../api/models';
import { DashboardLayout } from '../../models';

export const playlistsRoute = `/home/dashboards/${DashboardLayout.Playlist}`;

// The menu entry that grants the playlists page, as it does the dashboards.
const dashboardsMenuRoute = '/home/dashboards';

// The licence of the extension serving the playlists page: without a valid
// one, its page only tells so.
const playlistsLicense = 'epp';
export const playlistsLicenseEndpoint = `./api/internal.php?object=centreon_license_manager&action=licenseValid&productName=${playlistsLicense}`;

interface UsePlaylistsNavigationState {
  canNavigateToPlaylists: boolean;
  navigateToPlaylists: () => void;
}

// The playlists page comes from an extension: it can be reached only when an
// installed module serves it, its feature flag is on, its licence is valid
// and the user is allowed the dashboards menu entry, which the platform
// defines for both pages.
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

  const { data: license } = useFetchQuery<License>({
    decoder: licenseDecoder,
    getEndpoint: () => playlistsLicenseEndpoint,
    getQueryKey: () => ['license', playlistsLicense],
    queryOptions: { enabled: isServed && isAllowed, suspense: false }
  });

  return {
    canNavigateToPlaylists: isServed && isAllowed && Boolean(license?.success),
    navigateToPlaylists: (): void => {
      navigate(playlistsRoute);
    }
  };
};
