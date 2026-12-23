const uri = '/centreon/api/administration/access_groups';

const buildRow = (
  id: number,
  name: string,
  overrides: Record<string, unknown> = {}
) => ({
  '@id': `${uri}/${id}`,
  '@type': 'AccessGroup',
  action_accesses_count: 1,
  activated: true,
  alias: `${name} alias`,
  contact_groups_count: 0,
  contacts_count: 0,
  id,
  identity_provider_rules_count: 0,
  menu_accesses_count: 0,
  name,
  resource_accesses_count: 0,
  ...overrides
});

export const rows = [
  buildRow(1, 'Operators', {
    contact_groups_count: 1,
    contacts_count: 2,
    identity_provider_rules_count: 3
  }),
  buildRow(2, 'Guests', {
    activated: false,
    contacts_count: 4,
    identity_provider_rules_count: 1
  }),
  buildRow(3, 'Night shift')
];

export const buildListingResponse = (member: Array<object>) => ({
  '@context': '/centreon/api/contexts/AccessGroup',
  '@id': uri,
  '@type': 'Collection',
  member,
  totalItems: member.length
});

export const getDetailResponse = (id: number) => {
  const { activated, alias, name } = rows.find(
    (row) => row.id === id
  ) as (typeof rows)[number];

  return {
    action_accesses: [{ id: 40, name: 'Acknowledge' }],
    activated,
    alias,
    contact_groups: [{ id: 20, name: 'Supervisors' }],
    contacts: [
      { id: 10, is_administrator: true, name: 'Root' },
      { id: 11, is_administrator: false, name: 'Jane' }
    ],
    id,
    identity_provider_rules_count: 3,
    menu_accesses: [{ id: 30, name: 'Monitoring' }],
    name,
    resource_accesses: [{ id: 50, name: 'Paris hosts' }]
  };
};

export const choices = {
  action_accesses: { id: 41, name: 'Downtimes' },
  contact_groups: { id: 21, name: 'Network team' },
  contacts: { id: 12, name: 'Sam' },
  menu_accesses: { id: 31, name: 'Reporting' },
  resource_accesses: { id: 51, name: 'Lyon hosts' }
};
