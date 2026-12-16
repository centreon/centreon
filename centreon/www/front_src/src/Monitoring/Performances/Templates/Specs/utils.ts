// What the API answers, in the shape it answers it: snake_case keys, unset
// values left out.
const toCollection = (member: Array<object>, totalItems = member.length) => ({
  '@context': '/centreon/api/contexts/GraphTemplate',
  '@id': '/centreon/api/configuration/graph_templates',
  '@type': 'Collection',
  member,
  totalItems
});

// The template of every service without one.
export const defaultTemplate = {
  '@id': '/centreon/api/configuration/graph_templates/1',
  base: 1000,
  id: 1,
  is_default: true,
  name: 'Default_Performance',
  usage: { commands: 3, meta_services: 0, services: 120 }
};

// Bytes, never below zero.
export const storageTemplate = {
  '@id': '/centreon/api/configuration/graph_templates/2',
  base: 1024,
  comment: 'Disks and memory',
  id: 2,
  is_default: false,
  minimum_value: 0,
  name: 'Storage',
  usage: { commands: 0, meta_services: 1, services: 12 }
};

// Nothing uses it.
export const temperatureTemplate = {
  '@id': '/centreon/api/configuration/graph_templates/3',
  base: 1000,
  id: 3,
  is_default: false,
  minimum_value: -40.5,
  name: 'Temperature',
  usage: { commands: 0, meta_services: 0, services: 0 }
};

export const templates = [
  defaultTemplate,
  storageTemplate,
  temperatureTemplate
];

export const templatesResponse = toCollection(templates);

export const emptyTemplatesResponse = toCollection([]);
