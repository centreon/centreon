import { Resource } from '../../models';

export const model = 'claude-sonnet-4-6';

export const correlationResponse = {
  analysis: '## Likely root cause\n\n- The host db-server-01 is down.',
  model
};

export const resourceExplanationResponse = {
  explanation: '## What this means\n\n- The ping check lost all packets.',
  model
};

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
