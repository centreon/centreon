const uri = '/centreon/api/administration/resource_accesses';

const buildRow = (
  id: number,
  name: string,
  overrides: Record<string, unknown> = {}
) => ({
  '@id': `${uri}/${id}`,
  '@type': 'ResourceAccess',
  access_groups_count: 0,
  activated: true,
  description: `${name} description`,
  id,
  includes_all: [],
  name,
  ...overrides
});

export const rows = [
  buildRow(1, 'Operators', {
    access_groups_count: 2,
    includes_all: ['hosts', 'image_folders']
  }),
  buildRow(2, 'Guests', { access_groups_count: 1, activated: false }),
  buildRow(3, 'Auditors')
];

export const buildListingResponse = (member: Array<object>) => ({
  '@context': '/centreon/api/contexts/ResourceAccess',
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
    activated,
    all_host_groups: false,
    all_hosts: true,
    all_image_folders: true,
    all_service_groups: false,
    comment: 'Around the clock',
    description,
    excluded_hosts: [{ id: 31, name: 'srv-lab' }],
    host_categories: [{ id: 60, name: 'Paris' }],
    host_groups: [{ id: 40, name: 'Linux' }],
    hosts: [],
    id,
    image_folders: [],
    meta_services: [{ id: 70, name: 'Mean load' }],
    name,
    pollers: [{ id: 50, name: 'Central' }],
    service_categories: [{ id: 80, name: 'Disks' }],
    service_groups: [{ id: 90, name: 'Web' }]
  };
};

// One target by selector, whose id and name tell which list was asked for.
export const targets = {
  host_categories: { id: 104, name: 'Category of hosts' },
  host_groups: { id: 100, name: 'Group of hosts' },
  image_folders: { id: 105, name: 'Folder' },
  meta_services: { id: 102, name: 'Meta' },
  pollers: { id: 103, name: 'Remote' },
  service_categories: { id: 106, name: 'Category of services' },
  service_groups: { id: 101, name: 'Group of services' }
};

export const host = { id: 30, name: 'srv-web' };
export const accessGroup = { id: 21, name: 'Night shift' };
