export const windowsCommandLine =
  'installcma.ps /FINGERPRINT=wwwww  /COMPONENTS=agent,plugins /HOST=host_1 /ENDPOINT=https://central/centreon:4318';
export const linuxCommandLine =
  'installcma.ps /FINGERPRINT=lllllll  /COMPONENTS=agent,plugins /HOST=host_1 /ENDPOINT=https://central/centreon:4317';

export const installationCommandResponse = {
  linux_installation_command: linuxCommandLine,
  poller_id: 1,
  windows_installation_command: windowsCommandLine
};

export const otherWindowsCommandLine =
  'installcma.ps /FINGERPRINT=ooooo /ENDPOINT=https://poller/centreon:4318';

export const otherInstallationCommandResponse = {
  linux_installation_command: linuxCommandLine,
  poller_id: 2,
  windows_installation_command: otherWindowsCommandLine
};

const twoPollers = [
  { id: 1, name: 'poller 1' },
  { id: 2, name: 'poller 2' }
];

export const agentsWithoutCentral = Array.from({ length: 10 }, (_, id) => ({
  id,
  is_agent_initiated: true,
  name: `AC ${id}`,
  pollers: id === 1 ? [] : twoPollers,
  type: 'telegraf'
}));

export const agents = agentsWithoutCentral.map((agent) => {
  if (agent.id === 2) {
    return {
      ...agent,
      is_agent_initiated: true,
      pollers: [
        { id: 1, is_central: true, name: 'Central' },
        { id: 2, name: 'poller 2' }
      ],
      type: 'centreon-agent'
    };
  }

  if (agent.id === 3) {
    return { ...agent, is_agent_initiated: false, type: 'centreon-agent' };
  }

  return agent;
});

export const getAgentsResponse = (
  member: Array<object>,
  totalItems = member.length
): object => ({
  '@context': '/centreon/api/contexts/AgentConfiguration',
  '@id': '/centreon/api/configuration/agent-configurations',
  '@type': 'Collection',
  member,
  totalItems
});

const getListingResponse = (
  result: Array<object>,
  total = result.length
): object => ({
  meta: { limit: 10, page: 1, total },
  result
});

export const pollersResponse = getListingResponse([
  ...Array.from({ length: 9 }, (_, index) => ({
    id: index + 1,
    name: `poller${index + 1}`
  })),
  { id: 10, name: 'poller_10' }
]);

export const hostsResponse = getListingResponse([
  { address: '127.0.0.2', id: 1, name: 'central' }
]);

export const tokensResponse = getListingResponse([
  { creator: { id: 1, name: 'Admin' }, name: 'token 1' },
  { creator: { id: 1, name: 'Admin' }, name: 'token 2' }
]);

export const telegrafAgent = {
  connection_mode: 'secure',
  id: 1,
  name: 'agent',
  pollers: twoPollers,
  telegraf: {
    conf_certificate: '/sub/test.crt',
    conf_private_key: 'test.key',
    conf_server_port: 9090,
    otel_ca_certificate: 'test.crt',
    otel_private_key: 'test.key',
    otel_public_certificate: 'test.cer'
  },
  type: 'telegraf'
};

export const cmaAgent = {
  centreon_agent: {
    agent_initiated: true,
    create_host_auto: true,
    hosts: [
      {
        address: '127.0.0.2',
        id: 1,
        name: 'central',
        poller_ca_certificate: 'ca.crt',
        poller_ca_name: 'common name',
        port: 4317,
        token: { creator_id: 1, name: 'token 2' }
      }
    ],
    otel_private_key: 'private.key',
    otel_public_certificate: 'public.crt',
    poller_initiated: true,
    port: 4318,
    tokens: [{ creator_id: 1, name: 'token 1' }]
  },
  connection_mode: 'insecure',
  id: 2,
  name: 'AC 2',
  pollers: [{ id: 1, is_central: true, name: 'Central' }],
  type: 'centreon-agent'
};
