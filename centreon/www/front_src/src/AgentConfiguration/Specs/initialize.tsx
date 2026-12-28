import { SnackbarProvider } from '@centreon/ui';
import {
  defaultLimitPerPageAtom,
  type PlatformFeatures,
  platformFeaturesAtom,
  type User,
  userAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import {
  agentConfigurationsEndpoint,
  getAgentConfigurationEndpoint,
  getInstallationCommandEndpoint,
  getPollerLinkEndpoint,
  hostsConfigurationEndpoint,
  listTokensEndpoint,
  pollersEndpoint
} from '../api/endpoints';
import AgentConfigurationPage from '../Page';
import {
  agents,
  cmaAgent,
  getAgentsResponse,
  hostsResponse,
  installationCommandResponse,
  otherInstallationCommandResponse,
  pollersResponse,
  telegrafAgent,
  tokensResponse
} from './utils';

interface Props {
  // Replaces what the server answers for the agent of the same id.
  agent?: { id: number; [parameter: string]: unknown };
  // How long the details of an agent take, in milliseconds.
  detailDelay?: number;
  isAdmin?: boolean;
  isCloudPlatform?: boolean;
  isListingEmpty?: boolean;
  listing?: Array<object>;
  refusesPollerRemoval?: boolean;
  // What the server answers to a creation and to an update.
  saveError?: { message: string; statusCode: number };
  search?: string;
  storedColumnIds?: Array<string>;
  storedFilters?: object;
}

const mockRequests = ({
  agent: changedAgent,
  detailDelay,
  isListingEmpty,
  listing = agents,
  refusesPollerRemoval,
  saveError
}: Props): void => {
  const refusal = saveError && {
    response: { code: saveError.statusCode, message: saveError.message },
    statusCode: saveError.statusCode
  };

  interceptAPIRequest({
    alias: 'getAgentConfigurations',
    method: Method.GET,
    path: `**/api${agentConfigurationsEndpoint}?**`,
    response: isListingEmpty
      ? getAgentsResponse([])
      : getAgentsResponse(listing, 20)
  });

  interceptAPIRequest({
    alias: 'postAgentConfiguration',
    method: Method.POST,
    path: `**/api${agentConfigurationsEndpoint}`,
    response: { id: 10 },
    statusCode: 201,
    ...refusal
  });

  [telegrafAgent, cmaAgent].forEach((agent) => {
    interceptAPIRequest({
      alias: `getAgentConfiguration${agent.id}`,
      delay: detailDelay,
      method: Method.GET,
      path: `**/api${getAgentConfigurationEndpoint(agent)}`,
      response: agent.id === changedAgent?.id ? changedAgent : agent
    });
    interceptAPIRequest({
      alias: `putAgentConfiguration${agent.id}`,
      method: Method.PUT,
      path: `**/api${getAgentConfigurationEndpoint(agent)}`,
      response: {},
      ...refusal
    });
  });

  // Every agent, so a removal sent to another than the one asked shows in the
  // calls.
  agents.forEach(({ id }) => {
    interceptAPIRequest({
      alias: `deleteAgent${id}`,
      method: Method.DELETE,
      path: `**/api${getAgentConfigurationEndpoint({ id })}`,
      response: {}
    });
    interceptAPIRequest({
      alias: `deletePollerOfAgent${id}`,
      method: Method.DELETE,
      path: `**/api${getPollerLinkEndpoint({ agentId: id, pollerId: 1 })}`,
      ...(refusesPollerRemoval
        ? {
            response: { code: 403, message: 'You cannot remove this poller' },
            statusCode: 403
          }
        : { response: {} })
    });
  });

  interceptAPIRequest({
    alias: 'getPollers',
    method: Method.GET,
    path: `**${pollersEndpoint}?**`,
    response: pollersResponse
  });

  interceptAPIRequest({
    alias: 'getHosts',
    method: Method.GET,
    path: `**${hostsConfigurationEndpoint}?**`,
    response: hostsResponse
  });

  interceptAPIRequest({
    alias: 'getTokens',
    method: Method.GET,
    path: `**${listTokensEndpoint}?**`,
    response: tokensResponse
  });

  interceptAPIRequest({
    alias: 'getCommandDetails',
    method: Method.GET,
    path: `**${getInstallationCommandEndpoint(1)}`,
    response: installationCommandResponse
  });

  interceptAPIRequest({
    alias: 'getOtherCommandDetails',
    method: Method.GET,
    path: `**${getInstallationCommandEndpoint(2)}`,
    response: otherInstallationCommandResponse
  });
};

const initialize = ({
  isAdmin = true,
  isCloudPlatform = false,
  search = '',
  storedColumnIds,
  storedFilters,
  ...requests
}: Props = {}): void => {
  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  // The page is not reloaded between tests: neither the URL that drives the
  // form nor the stored filters may leak into the next one.
  window.history.pushState({}, '', `${window.location.pathname}${search}`);
  window.localStorage.clear();

  // The literal keys of the former page.
  if (storedFilters) {
    window.localStorage.setItem(
      'centreon-app-agent-configuration-25.10-_filters',
      JSON.stringify(storedFilters)
    );
  }

  if (storedColumnIds) {
    window.localStorage.setItem(
      'centreon-app-agent-configuration-25.10-_column-ids',
      JSON.stringify(storedColumnIds)
    );
  }

  const store = createStore();

  store.set(userAtom, {
    isAdmin,
    locale: 'en',
    timezone: 'Europe/Paris'
  } as User);
  store.set(defaultLimitPerPageAtom, 10);
  store.set(platformFeaturesAtom, {
    featureFlags: {},
    isCloudPlatform
  } as unknown as PlatformFeatures);

  mockRequests(requests);

  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  render(
    <Router>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              <AgentConfigurationPage />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );
};

export default initialize;
