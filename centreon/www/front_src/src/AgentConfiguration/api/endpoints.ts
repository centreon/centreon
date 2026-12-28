import { buildListingEndpoint, type ListingParameters } from '@centreon/ui';

import dayjs from 'dayjs';

// Served by API Platform at `./api`; the selectors of the form still read the
// Core API, under the default `./api/latest`.
export const agentConfigurationsBaseEndpoint = './api';

export const agentConfigurationsEndpoint =
  '/configuration/agent-configurations';

export const pollersEndpoint = '/configuration/monitoring-servers';

export const getPollersEndpoint = (parameters: ListingParameters): string =>
  buildListingEndpoint({
    baseEndpoint: pollersEndpoint,
    parameters
  });

export const getAgentConfigurationEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${agentConfigurationsEndpoint}/${id}`;

export const getPollerLinkEndpoint = ({
  agentId,
  pollerId
}: {
  agentId: number;
  pollerId: number;
}): string =>
  `${getAgentConfigurationEndpoint({ id: agentId })}/pollers/${pollerId}`;

export const getInstallationCommandEndpoint = (id: number) =>
  `${agentConfigurationsEndpoint}/installation-command/${id}`;

export const hostsConfigurationEndpoint = '/configuration/hosts';

export const listTokensEndpoint = '/administration/tokens';

export const tokensSearchConditions = [
  {
    field: 'type',
    values: {
      $eq: 'cma'
    }
  },
  {
    field: 'is_revoked',
    values: {
      $eq: false
    }
  },
  {
    field: 'expiration_date',
    values: {
      $eq: null,
      $ge: dayjs(Date.now())
    }
  }
];

export const getTokensEndpoint = (parameters: ListingParameters): string => {
  return buildListingEndpoint({
    baseEndpoint: listTokensEndpoint,
    parameters: {
      ...parameters,
      search: {
        conditions: [
          ...(parameters?.search?.conditions || []),
          ...(tokensSearchConditions as NonNullable<
            NonNullable<
              Parameters<typeof buildListingEndpoint>[0]['parameters']['search']
            >['conditions']
          >)
        ]
      }
    }
  });
};

export const getHostsEndpoint = (parameters: ListingParameters): string => {
  // The typed text only: the field also excludes the selected host.
  const condition = parameters?.search?.conditions?.find(
    ({ values }) => values?.$lk
  );

  return buildListingEndpoint({
    baseEndpoint: hostsConfigurationEndpoint,
    parameters: {
      ...parameters,
      search: {
        conditions: condition ? [condition] : []
      }
    }
  });
};
