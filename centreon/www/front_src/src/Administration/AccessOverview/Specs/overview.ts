const sections = [
  { id: 1, name: 'Home', pages_count: 6 },
  { id: 2, name: 'Monitoring', pages_count: 20 },
  { id: 6, name: 'Configuration', pages_count: 60 }
];

const everySection = [
  { pages_count: 6, section_id: 1, writable_pages_count: 6 },
  { pages_count: 20, section_id: 2, writable_pages_count: 20 },
  { pages_count: 60, section_id: 6, writable_pages_count: 60 }
];

export const buildRule = (change: object = {}): object => ({
  actions_count: 12,
  activated: true,
  alias: 'Runs the whole platform',
  hosts_count: 1240,
  id: 1,
  name: 'IT operations',
  sections: everySection,
  users_count: 12,
  ...change
});

export const buildOverview = (change: object = {}): object => ({
  access_rules: [
    buildRule(),
    buildRule({
      alias: 'Network team',
      hosts_count: 312,
      id: 2,
      name: 'Network team',
      sections: [{ pages_count: 4, section_id: 2, writable_pages_count: 0 }],
      users_count: 6
    })
  ],
  administrators_count: 4,
  calculated_at: new Date().toISOString(),
  hosts_count: 1240,
  menu_sections: sections,
  restricted_users_count: 39,
  sensitive_rights: [
    { access_rules_count: 2, right: 'change_configuration', users_count: 18 },
    { access_rules_count: 1, right: 'deploy_configuration', users_count: 12 },
    { access_rules_count: 0, right: 'change_access_rules', users_count: 0 }
  ],
  users_without_rule: [],
  users_without_rule_count: 0,
  ...change
});

export const buildUserAccess = (change: object = {}): object => ({
  access_rules: [
    { id: 2, name: 'Network team', source: 'contact_group', source_name: 'IT' },
    { id: 2, name: 'Network team', source: 'user', source_name: null }
  ],
  actions_count: 6,
  hosts_count: 312,
  id: 7,
  is_administrator: false,
  name: 'emma',
  sections: [{ pages_count: 4, section_id: 2, writable_pages_count: 0 }],
  ...change
});
