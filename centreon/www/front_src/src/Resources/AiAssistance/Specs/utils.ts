import { Resource, ResourceListing } from '../../models';

export const model = 'claude-sonnet-4-6';

export const filterTranslationResponse = {
  intent: 'filter',
  query: 'type:service status:critical',
  scope: null
};

export const emptyFilterTranslationResponse = {
  intent: 'filter',
  query: '',
  scope: null
};

export const explainCurrentViewResponse = {
  intent: 'explain',
  query: '',
  scope: 'current'
};

export const correlationResponse = {
  analysis: '## Likely root cause\n\n- The host db-server-01 is down.',
  model
};

export const resourceExplanationResponse = {
  explanation: '## What this means\n\n- The ping check lost all packets.',
  model
};

// The resources the Ask AI explanation runs on: what the listing displays.
export const displayedListing = {
  meta: { limit: 30, page: 1, total: 2 },
  result: [
    {
      name: 'Ping',
      parent: { name: 'db-server-01' },
      status: { name: 'CRITICAL', severity_code: 1 },
      type: 'service'
    },
    {
      name: 'db-server-01',
      status: { name: 'DOWN', severity_code: 1 },
      type: 'host'
    }
  ]
} as unknown as ResourceListing;

export const selectedResources = [
  {
    duration: '2h 31m',
    information: 'CRITICAL - Packet loss = 100%',
    name: 'Ping',
    parent: { name: 'db-server-01' },
    status: { name: 'CRITICAL', severity_code: 1 },
    type: 'service'
  },
  {
    information: 'Host unreachable',
    name: 'db-server-01',
    status: { name: 'DOWN', severity_code: 1 },
    type: 'host'
  }
] as unknown as Array<Resource>;

export const aiErrorMessage = 'The AI provider did not answer';

export const getErrorResponse = (code: number): object => ({
  code,
  message: aiErrorMessage
});

// A page of the listing of the derived filter: the Ask AI explanation runs on
// the first one.
export const getDerivedListing = (page = 1): ResourceListing =>
  ({
    meta: { limit: 30, page, total: 31 },
    result: [
      {
        name: page === 1 ? 'Disk-/var' : 'Disk-/home',
        parent: { name: 'db-server-01' },
        status: { name: 'CRITICAL', severity_code: 1 },
        type: 'service'
      }
    ]
  }) as unknown as ResourceListing;

export const derivedQuery = 'status:critical';

export const explainDerivedQueryResponse = {
  intent: 'explain',
  query: derivedQuery,
  scope: 'query'
};

export const unsupportedResponse = {
  intent: 'unsupported',
  query: '',
  scope: null
};
