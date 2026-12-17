import { SnackbarProvider } from '@centreon/ui';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';

import {
  aiAlertCorrelationEndpoint,
  aiAvailabilityEndpoint,
  aiResourceExplanationEndpoint,
  aiResourceFilterEndpoint
} from '../api/endpoints';
import {
  correlationResponse,
  getErrorResponse,
  resourceExplanationResponse
} from './utils';

interface Availability {
  is_available: boolean;
  reason?: string | null;
}

type AiCall = 'correlateAlerts' | 'explainResource' | 'translateFilter';

interface Props {
  availability?: Availability;
  // The status the availability endpoint answers with.
  availabilityStatus?: number;
  // How long the availability endpoint takes to answer, in ms.
  availabilityDelay?: number;
  // The AI calls that fail, with the status they answer.
  failures?: Partial<Record<AiCall, number>>;
  // What the resource filter translation answers.
  filterTranslation?: object;
  // What the AI calls answer, when not the default response.
  responses?: Partial<Record<AiCall, object>>;
}

const initialize = (
  component: JSX.Element,
  {
    availability = { is_available: true },
    availabilityDelay = 0,
    availabilityStatus = 200,
    failures = {},
    filterTranslation,
    responses = {}
  }: Props = {}
): ReturnType<typeof createStore> => {
  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  const interceptAiCall = ({
    alias,
    path,
    response
  }: {
    alias: AiCall;
    path: string;
    response?: object;
  }): void => {
    const statusCode = failures[alias];

    interceptAPIRequest({
      alias,
      method: Method.POST,
      path,
      response: statusCode
        ? getErrorResponse(statusCode)
        : (responses[alias] ?? response),
      statusCode
    });
  };

  interceptAPIRequest({
    alias: 'getAiAvailability',
    delay: availabilityDelay,
    method: Method.GET,
    path: `**/api${aiAvailabilityEndpoint}`,
    response:
      availabilityStatus === 200
        ? availability
        : getErrorResponse(availabilityStatus),
    statusCode: availabilityStatus
  });

  if (filterTranslation || failures.translateFilter) {
    interceptAiCall({
      alias: 'translateFilter',
      path: `**/api${aiResourceFilterEndpoint}`,
      response: filterTranslation
    });
  }

  interceptAiCall({
    alias: 'correlateAlerts',
    path: `**/api${aiAlertCorrelationEndpoint}`,
    response: correlationResponse
  });

  interceptAiCall({
    alias: 'explainResource',
    path: `**/api${aiResourceExplanationEndpoint}`,
    response: resourceExplanationResponse
  });

  const store = createStore();

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  render(
    <SnackbarProvider>
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>{component}</Provider>
      </QueryClientProvider>
    </SnackbarProvider>
  );

  return store;
};

export default initialize;
