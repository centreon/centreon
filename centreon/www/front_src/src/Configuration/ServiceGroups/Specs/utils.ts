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

export const getServiceGroupResponse = (id: number) => {
  const { activated, alias, name } = getListingResponse().member.find(
    (group) => group.id === id
  ) as { activated: boolean; alias: string; name: string };

  return { activated, alias, id, name, service_templates: [], services: [] };
};
