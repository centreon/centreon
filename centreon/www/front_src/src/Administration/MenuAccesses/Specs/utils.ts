const uri = '/centreon/api/administration/menu_accesses';

const buildRow = (
  id: number,
  name: string,
  overrides: Record<string, unknown> = {}
) => ({
  '@id': `${uri}/${id}`,
  '@type': 'MenuAccess',
  access_groups_count: 0,
  activated: true,
  alias: `${name} alias`,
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
  '@context': '/centreon/api/contexts/MenuAccess',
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
    access_groups: [{ id: 20, name: 'Day shift' }],
    activated,
    alias,
    comment: 'Around the clock',
    id,
    name,
    // 99 is a page the platform does not show
    pages: [
      { id: 100, right: 'read_write' },
      { id: 110, right: 'read_write' },
      { id: 111, right: 'read_only' },
      // given by another tool: this page has no read-only right
      { id: 112, right: 'read_only' },
      { id: 99, right: 'read_write' }
    ]
  };
};

const buildPage = (
  id: number,
  name: string,
  parentId?: number,
  overrides: Record<string, unknown> = {}
) => ({
  '@id': `${uri}/${id}`,
  '@type': 'MenuPageOutput',
  has_read_only_right: false,
  id,
  name,
  parent_id: parentId,
  ...overrides
});

export const pages = [
  buildPage(100, 'Configuration'),
  buildPage(110, 'Hosts', 100),
  buildPage(111, 'Host templates', 110, { has_read_only_right: true }),
  buildPage(112, 'Host groups', 110, { section: 'Groups' }),
  buildPage(200, 'Reporting'),
  buildPage(210, 'Availability', 200)
];

export const accessGroup = { id: 21, name: 'Night shift' };
