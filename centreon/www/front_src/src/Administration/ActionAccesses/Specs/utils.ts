const uri = '/centreon/api/administration/action_accesses';

const buildRow = (
  id: number,
  name: string,
  overrides: Record<string, unknown> = {}
) => ({
  '@id': `${uri}/${id}`,
  '@type': 'ActionAccess',
  access_groups_count: 0,
  activated: true,
  description: `${name} description`,
  id,
  name,
  ...overrides
});

export const rows = [
  buildRow(1, 'Operators', { access_groups_count: 2 }),
  buildRow(2, 'Guests', { access_groups_count: 1, activated: false }),
  buildRow(3, 'Auditors')
];

export const buildListingResponse = (member: Array<object>) => ({
  '@context': '/centreon/api/contexts/ActionAccess',
  '@id': uri,
  '@type': 'Collection',
  member,
  totalItems: member.length
});

export const getDetailResponse = (id: number) => {
  const { activated, description, name } = rows.find(
    (row) => row.id === id
  ) as (typeof rows)[number];

  return {
    access_groups: [{ id: 20, name: 'Day shift' }],
    // the last one is not offered: a remote server does not have it
    actions: ['top_counter', 'host_comment', 'host_checks'],
    activated,
    description,
    id,
    name
  };
};

const buildAction = (id: string, category: string) => ({
  '@id': `${uri}/${id}`,
  '@type': 'AccessActionOutput',
  category,
  id
});

export const actions = [
  buildAction('top_counter', 'global'),
  buildAction('poller_listing', 'global'),
  buildAction('host_comment', 'host'),
  buildAction('host_acknowledgement', 'host'),
  buildAction('host_schedule_downtime', 'host')
];

export const accessGroup = { id: 21, name: 'Night shift' };
