// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import type { Actions } from '@centreon/ui';
import { getData, useRequest, useSnackbar } from '@centreon/ui';
import {
  acknowledgementAtom,
  aclAtom,
  defaultLimitPerPageAtom,
  downtimeAtom,
  intervalLengthAtom,
  isAdditiveInheritanceEnabledAtom,
  isResourceStatusFullSearchEnabledAtom,
  platformNameAtom,
  platformVersionsAtom,
  refreshIntervalAtom,
  statisticsRefreshIntervalAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { useAtom, useSetAtom } from 'jotai';
import { equals, isNil, not, path, pathEq } from 'ramda';
import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useSearchParams } from 'react-router';

import { logoutEndpoint } from '../api/endpoint';
import { loginPageCustomisationEndpoint } from '../Login/api/endpoint';
import { areUserParametersLoadedAtom } from '../Main/useUser';
import useNavigation from '../Navigation/useNavigation';
import reactRoutes from '../reactRoutes/routeMap';
import {
  aclEndpoint,
  parametersEndpoint,
  userPermissionsEndpoint
} from './endpoint';
import { CustomLoginPlatform, DefaultParameters } from './models';
import { labelYouAreDisconnected } from './translatedLabels';
import usePendo from './usePendo';

// Same default as the API when the platform setting is missing or invalid.
const fallbackLimitPerPage = 30;

const getDefaultLimitPerPage = (limit: unknown): number =>
  Number.isInteger(limit) && (limit as number) > 0
    ? (limit as number)
    : fallbackLimitPerPage;

const keepAliveEndpoint =
  './api/internal.php?object=centreon_keepalive&action=keepAlive';

interface UseAppState {
  hasMinArgument: () => boolean;
}

const useApp = (): UseAppState => {
  const { t } = useTranslation();

  const keepAliveIntervalRef = useRef<NodeJS.Timer | null>(null);
  const isLoggingOutRef = useRef(false);
  usePendo();

  const navigate = useNavigate();
  const [searchParams] = useSearchParams();

  const { showErrorMessage } = useSnackbar();

  const { sendRequest: keepAliveRequest } = useRequest({
    httpCodesBypassErrorSnackbar: [401],
    request: getData
  });
  const { sendRequest: getParameters } = useRequest<DefaultParameters>({
    httpCodesBypassErrorSnackbar: [401, 403],
    request: getData
  });

  const { sendRequest: getUserPermissions } = useRequest<DefaultParameters>({
    httpCodesBypassErrorSnackbar: [401, 403],
    request: getData
  });

  const { sendRequest: getResourcesAcl } = useRequest<Actions>({
    httpCodesBypassErrorSnackbar: [401],
    request: getData
  });

  const { sendRequest: logoutRequest } = useRequest({
    request: getData
  });

  const { sendRequest: getCustomPlatformRequest } =
    useRequest<CustomLoginPlatform>({
      httpCodesBypassErrorSnackbar: [404, 401],
      request: getData
    });

  const [platformVersion] = useAtom(platformVersionsAtom);
  const setDowntime = useSetAtom(downtimeAtom);
  const setRefreshInterval = useSetAtom(refreshIntervalAtom);
  const setStatisticsRefreshInterval = useSetAtom(
    statisticsRefreshIntervalAtom
  );
  const setResourcesAcl = useSetAtom(aclAtom);
  const setAcknowledgement = useSetAtom(acknowledgementAtom);
  const setAreUserParametersLoaded = useSetAtom(areUserParametersLoadedAtom);
  const setPlaformName = useSetAtom(platformNameAtom);
  const setUserPermissions = useSetAtom(userPermissionsAtom);
  const setIsResourceStatusFullSearchEnabled = useSetAtom(
    isResourceStatusFullSearchEnabledAtom
  );
  const setIsAdditiveInheritanceEnabled = useSetAtom(
    isAdditiveInheritanceEnabledAtom
  );
  const setIntervalLength = useSetAtom(intervalLengthAtom);
  const setDefaultLimitPerPage = useSetAtom(defaultLimitPerPageAtom);

  const { getNavigation } = useNavigation();

  const logout = (): void => {
    // Several requests can fail at once when the session is lost.
    if (isLoggingOutRef.current) {
      return;
    }
    isLoggingOutRef.current = true;

    // Leaving the page cancels this request: nothing can wait for its answer.
    logoutRequest({
      data: {},
      endpoint: logoutEndpoint
    }).catch(() => undefined);
    setAreUserParametersLoaded(false);
    showErrorMessage(t(labelYouAreDisconnected), { persist: true });
    navigate(reactRoutes.login);
  };

  useEffect(() => {
    getNavigation();

    getParameters({
      endpoint: parametersEndpoint
    })
      .then((retrievedParameters) => {
        setDowntime({
          duration: Number.parseInt(
            retrievedParameters.monitoring_default_downtime_duration,
            10
          ),
          fixed: retrievedParameters.monitoring_default_downtime_fixed,
          with_services:
            retrievedParameters.monitoring_default_downtime_with_services
        });
        setRefreshInterval(
          Number.parseInt(
            retrievedParameters.monitoring_default_refresh_interval,
            10
          )
        );

        setStatisticsRefreshInterval(
          Number.parseInt(
            retrievedParameters?.statistics_default_refresh_interval,
            10
          )
        );

        setAcknowledgement({
          force_active_checks:
            retrievedParameters.monitoring_default_acknowledgement_force_active_checks,
          notify: retrievedParameters.monitoring_default_acknowledgement_notify,
          persistent:
            retrievedParameters.monitoring_default_acknowledgement_persistent,
          sticky: retrievedParameters.monitoring_default_acknowledgement_sticky,
          with_services:
            retrievedParameters.monitoring_default_acknowledgement_with_services
        });
        setIsResourceStatusFullSearchEnabled(
          retrievedParameters.is_resource_status_full_search_enabled
        );
        setIsAdditiveInheritanceEnabled(
          retrievedParameters.is_additive_inheritance_enabled
        );
        // Absent, the atom keeps the engine's default.
        if (!isNil(retrievedParameters.monitoring_interval_length)) {
          setIntervalLength(retrievedParameters.monitoring_interval_length);
        }
        setDefaultLimitPerPage(
          getDefaultLimitPerPage(retrievedParameters.default_limit_per_page)
        );
      })
      .catch((error) => {
        // Listings wait for this value, so they must get one either way.
        setDefaultLimitPerPage(fallbackLimitPerPage);

        if (pathEq(401, ['response', 'status'])(error)) {
          logout();
        }
      });

    getUserPermissions({
      endpoint: userPermissionsEndpoint
    })
      .then(setUserPermissions)
      .catch((error) => {
        if (pathEq(401, ['response', 'status'])(error)) {
          logout();
        }
      });

    getResourcesAcl({
      endpoint: aclEndpoint
    })
      .then((retrievedAcl) => {
        setResourcesAcl({ actions: retrievedAcl });
      })
      .catch((error) => {
        if (pathEq(401, ['response', 'status'])(error)) {
          logout();
        }
      });

    if (path(['modules', 'centreon-it-edition-extensions'], platformVersion)) {
      getCustomPlatformRequest({
        endpoint: loginPageCustomisationEndpoint
      })
        .then(({ platform_name }) => setPlaformName(platform_name))
        .catch(() => undefined);
    }
  }, []);

  const hasMinArgument = (): boolean => equals(searchParams.get('min'), '1');

  const keepAlive = (): void => {
    keepAliveRequest({
      endpoint: keepAliveEndpoint
    }).catch((error) => {
      if (not(pathEq(401, ['response', 'status'], error))) {
        return;
      }
      logout();

      clearInterval(keepAliveIntervalRef.current as NodeJS.Timer);
    });
  };

  useEffect(() => {
    keepAlive();

    keepAliveIntervalRef.current = setInterval(keepAlive, 15000);

    return (): void => {
      clearInterval(keepAliveIntervalRef.current as NodeJS.Timer);
    };
  }, []);

  return {
    hasMinArgument
  };
};

export default useApp;
