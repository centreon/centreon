// Inline PNG: `useLoadImage` only needs `onload` to fire.
export const serviceTemplateIcon =
  'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAFUlEQVR42mNg6O4mDY1qGNUwfDUAAED3FhAEZJ4nAAAAAElFTkSuQmCC';

const genid = (id: string): string => `/centreon/api/.well-known/genid/${id}`;

// Rows: 1 full; 2 without alias, icon, intervals or parent (`skip_null_values`);
// 3 locked, null icon, a normal interval only. `totalItems` exceeds the page;
// undeclared JSON-LD keys (`@id`/`@type`) must be ignored.
export const getListingResponse = () => ({
  '@context': '/centreon/api/contexts/ServiceTemplate',
  '@id': '/centreon/api/configuration/service_templates',
  '@type': 'Collection',
  member: [
    {
      '@id': '/centreon/api/configuration/service_templates/1',
      '@type': 'ServiceTemplate',
      alias: 'Generic service',
      icon: {
        '@id': genid('8f3c2a1b9e7d4c6a5b0f'),
        '@type': 'Icon',
        id: 5,
        name: 'centreon.png',
        url: serviceTemplateIcon
      },
      id: 1,
      is_locked: false,
      name: 'generic-service-custom',
      normal_check_interval: 5,
      retry_check_interval: 1,
      template: {
        '@id': genid('1d9e4b7c2a6f3e8b0c5a'),
        '@type': 'Template',
        id: 2,
        name: 'generic-service'
      }
    },
    {
      '@id': '/centreon/api/configuration/service_templates/2',
      '@type': 'ServiceTemplate',
      id: 2,
      is_locked: false,
      name: 'generic-service'
    },
    {
      '@id': '/centreon/api/configuration/service_templates/3',
      '@type': 'ServiceTemplate',
      alias: 'Cpu',
      icon: null,
      id: 3,
      is_locked: true,
      name: 'OS-Linux-SNMP-cpu-custom',
      normal_check_interval: 3,
      template: {
        '@id': genid('6b2e9f4a1c8d7e3b5a0c'),
        '@type': 'Template',
        id: 4,
        name: 'OS-Linux-SNMP-cpu'
      }
    }
  ],
  totalItems: 30
});

export const emptyListingResponse = {
  '@context': '/centreon/api/contexts/ServiceTemplate',
  '@id': '/centreon/api/configuration/service_templates',
  '@type': 'Collection',
  member: [],
  totalItems: 0
};
