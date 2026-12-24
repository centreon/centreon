// Shaped as the API contract of MON-213279: JSON-LD, keys in snake_case.
export const getListingResponse = () => ({
  '@context': '/centreon/api/contexts/ServiceGroup',
  '@id': '/centreon/api/configuration/service_groups',
  '@type': 'Collection',
  member: [
    {
      '@id': '/centreon/api/configuration/service_groups/1',
      '@type': 'ServiceGroup',
      activated: true,
      alias: 'Web services',
      id: 1,
      name: 'web-sg'
    },
    {
      '@id': '/centreon/api/configuration/service_groups/2',
      '@type': 'ServiceGroup',
      activated: false,
      alias: 'Database services',
      id: 2,
      name: 'db-sg'
    },
    // A second activated group: a deactivated row is not selectable, so
    // without it there is only one row a massive action can act on.
    {
      '@id': '/centreon/api/configuration/service_groups/3',
      '@type': 'ServiceGroup',
      activated: true,
      alias: 'Mail services',
      id: 3,
      name: 'mail-sg'
    }
  ],
  totalItems: 3
});

// A group without an alias: the column is optional in the database.
export const getListingWithoutAliasResponse = () => ({
  ...getListingResponse(),
  member: [
    {
      '@id': '/centreon/api/configuration/service_groups/4',
      '@type': 'ServiceGroup',
      activated: true,
      alias: null,
      id: 4,
      name: 'no-alias-sg'
    },
    ...getListingResponse().member
  ],
  totalItems: 4
});

export const emptyListingResponse = {
  '@context': '/centreon/api/contexts/ServiceGroup',
  '@id': '/centreon/api/configuration/service_groups',
  '@type': 'Collection',
  member: [],
  totalItems: 0
};

// Group 1 carries every field and relation; the others are bare, as a group
// made through CLAPI can be.
export const getServiceGroupResponse = (
  id: number,
  { isCloudPlatform = false }: { isCloudPlatform?: boolean } = {}
) => {
  const { activated, alias, name } = getListingResponse().member.find(
    (group) => group.id === id
  ) as { activated: boolean; alias: string; name: string };

  if (id !== 1) {
    return { activated, alias, id, name, service_templates: [], services: [] };
  }

  return {
    activated,
    alias,
    comment: 'Front web',
    geo_coords: '48.85,2.35',
    id,
    name,
    // Left out on-premise.
    ...(isCloudPlatform && {
      resource_access_rules: [{ id: 1, name: 'Web team' }]
    }),
    service_templates: [
      {
        host_template: { id: 3, name: 'generic-host' },
        service_template: { id: 10, name: 'generic-active-service' }
      }
    ],
    services: [
      {
        host: { id: 12, name: 'srv-web-01' },
        id: 340,
        name: 'srv-web-01 / HTTP'
      }
    ]
  };
};

const hydraCollection = (member: Array<object>) => ({
  '@context': '/centreon/api/contexts/Collection',
  '@id': '/centreon/api/configuration/service_groups',
  '@type': 'Collection',
  member,
  totalItems: member.length
});

export const servicesSelectorResponse = hydraCollection([
  { host: { id: 12, name: 'srv-web-01' }, id: 340, name: 'srv-web-01 / HTTP' },
  { host: { id: 13, name: 'srv-db-01' }, id: 341, name: 'srv-db-01 / MySQL' }
]);

// A pair has no id of its own.
export const serviceTemplatesSelectorResponse = hydraCollection([
  {
    host_template: { id: 3, name: 'generic-host' },
    name: 'generic-host / generic-active-service',
    service_template: { id: 10, name: 'generic-active-service' }
  },
  {
    host_template: { id: 4, name: 'linux-host' },
    name: 'linux-host / linux-disk',
    service_template: { id: 11, name: 'linux-disk' }
  }
]);

// The Core API, in its own format.
export const resourceAccessRulesResponse = {
  meta: { limit: 10, page: 1, total: 2 },
  result: [
    { id: 1, name: 'Web team' },
    { id: 2, name: 'DB team' }
  ]
};
