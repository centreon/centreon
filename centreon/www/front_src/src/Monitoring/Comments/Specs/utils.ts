// What the API answers, in the shape it answers it: snake_case keys, unset
// values left out.
const toCollection = (member: Array<object>, totalItems = member.length) => ({
  '@context': '/centreon/api/contexts/Comment',
  '@id': '/centreon/api/monitoring/comments',
  '@type': 'Collection',
  member,
  totalItems
});

export const xssText =
  '<img src=x onerror=alert(1)> see https://example.com/runbook';

const hostComment = {
  '@id': '/centreon/api/monitoring/comments/1',
  author: 'admin',
  entry_time: '2026-12-10T09:30:00+00:00',
  entry_type: 'user',
  host: { id: 10, name: 'web-01' },
  id: 1,
  persistent: true,
  resource_type: 'host',
  text: 'Disk replaced'
};

export const commentsResponse = toCollection(
  [
    hostComment,
    {
      '@id': '/centreon/api/monitoring/comments/2',
      author: 'jdoe',
      entry_time: '2026-12-11T14:00:00+00:00',
      entry_type: 'user',
      host: { id: 10, name: 'web-01' },
      id: 2,
      persistent: false,
      resource_type: 'service',
      service: { description: 'HTTP', id: 20, name: 'HTTP' },
      text: xssText
    },
    {
      '@id': '/centreon/api/monitoring/comments/3',
      entry_time: '2026-12-12T08:00:00+00:00',
      entry_type: 'acknowledgement',
      host: { id: 30, name: '_Module_Meta' },
      id: 3,
      persistent: true,
      resource_type: 'service',
      service: { description: 'meta_1', id: 40, name: 'Global latency' }
    }
  ],
  42
);

export const emptyCommentsResponse = toCollection([]);

// One host comment for each text, in the order given.
export const toCommentsResponse = (texts: Array<string>) =>
  toCollection(
    texts.map((text, index) => ({
      ...hostComment,
      '@id': `/centreon/api/monitoring/comments/${index + 1}`,
      id: index + 1,
      text
    }))
  );

export const hostChoicesResponse = toCollection([
  { id: 10, name: 'web-01' },
  { id: 11, name: 'web-02' }
]);

export const serviceChoicesResponse = toCollection([
  { host_id: 10, name: 'web-01 / HTTP', service_id: 20 },
  { host_id: 11, name: 'web-02 / HTTP', service_id: 21 }
]);

export const resolvedHostResponse = toCollection([{ id: 10, name: 'web-01' }]);
