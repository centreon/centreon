// DEMO ONLY, never merged: it stands in for the Service Templates API while
// the backend builds it, so the React page can be tried on a dev platform.
// It answers the `./api/configuration/service_templates…` routes from an
// in-memory store seeded with the spec fixtures, and grants the service
// template write permission; every other request reaches the real backend.
// Data resets on each page load. Drop this branch as the endpoints land.
import axios from 'axios';
import { mergeDeepRight } from 'ramda';

import { serviceTemplatesListEndpoint } from '../api/endpoints';
import {
  getFormSelectorResponses,
  getNotificationsResponse,
  getParentTemplateMacrosResponse,
  getServiceTemplateResponse,
  serviceTemplateIcon
} from '../Specs/utils';

type Entity = Record<string, unknown> & { id: number; name: string };
type Detail = Record<string, unknown> & { id: number; name: string };

const latency = 200;

const isObject = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && value !== null && !Array.isArray(value);

const uniqueById = (entities: Array<Entity>): Array<Entity> => [
  ...new Map(entities.map((entity) => [entity.id, entity])).values()
];

// Every selector's options but the parent templates (read from the store), by
// the route segment the form reads them from.
const selectors: Record<string, Array<Entity>> = Object.fromEntries(
  Object.entries(getFormSelectorResponses())
    .filter(([endpoint]) => !endpoint.endsWith('/service_templates'))
    .map(([endpoint, response]) => [
      endpoint.replace(`${serviceTemplatesListEndpoint}/`, ''),
      response.member as Array<Entity>
    ])
);

// A few more host templates, so the linked host templates selector scrolls.
selectors.host_templates = uniqueById([
  ...(selectors.host_templates ?? []),
  { id: 14, name: 'App-Web-Apache' },
  { id: 15, name: 'Net-Cisco-Standard' },
  { id: 16, name: 'OS-Linux-NRPE' }
]);
// The check command decoder reads whether a command runs on the agent.
selectors.commands = (selectors.commands ?? []).map((command) => ({
  is_centreon_monitoring_agent: false,
  ...command
}));

const store = new Map<number, Detail>();
let nextId = 1;

const templateName = (id: unknown): string | undefined =>
  typeof id === 'number' ? store.get(id)?.name : undefined;

const lookUp = (kind: string, id: unknown): Entity | null => {
  if (typeof id !== 'number') {
    return null;
  }

  if (kind === 'service_templates') {
    return { id, name: templateName(id) ?? `#${id}` };
  }

  return (
    selectors[kind]?.find((entity) => entity.id === id) ?? {
      id,
      name: `#${id}`
    }
  );
};

// A payload key holding one id, the detail key holding the entity, and where
// to look the entity up. Applied at any depth: `check_options.command_id`,
// `monitoring_engine.icon_id`, `notifications.timeperiod_id`…
const singleReferences: Record<string, [string, string]> = {
  check_timeperiod_id: ['check_period', 'timeperiods'],
  command_id: ['command', 'commands'],
  event_handler_command_id: ['event_handler', 'commands'],
  graph_template_id: ['graph_template', 'graph_templates'],
  icon_id: ['icon', 'medias'],
  service_template_id: ['template', 'service_templates'],
  severity_id: ['severity', 'service_severities'],
  timeperiod_id: ['timeperiod', 'timeperiods']
};

// The same for the lists of ids. `contacts` and `contact_groups` keep their
// name: the payload sends ids where the detail holds entities.
const listReferences: Record<string, [string, string]> = {
  category_ids: ['categories', 'service_categories'],
  contact_groups: ['contact_groups', 'contact_groups'],
  contacts: ['contacts', 'contacts'],
  host_template_ids: ['host_templates', 'host_templates'],
  trap_ids: ['traps', 'traps']
};

let nextMacroId = 1000;

// A create or update body, turned into the detail the form reads back: ids
// become the named entities the decoders expect.
const toDetail = (
  payload: Record<string, unknown>,
  current: Record<string, unknown> = {}
): Record<string, unknown> =>
  Object.entries(payload).reduce<Record<string, unknown>>(
    (detail, [key, value]) => {
      const mode = key.endsWith('_to_add')
        ? 'add'
        : key.endsWith('_to_remove')
          ? 'remove'
          : null;
      const baseKey = mode ? key.replace(/_to_(add|remove)$/, '') : key;

      if (singleReferences[baseKey]) {
        const [target, kind] = singleReferences[baseKey];

        return { ...detail, [target]: lookUp(kind, value) };
      }

      if (listReferences[baseKey] && Array.isArray(value)) {
        const [target, kind] = listReferences[baseKey];
        const ids = value.map((item) => (isObject(item) ? item.id : item));
        const existing = (current[target] as Array<Entity> | undefined) ?? [];

        if (mode === 'remove') {
          return {
            ...detail,
            [target]: existing.filter((entity) => !ids.includes(entity.id))
          };
        }

        const added = ids
          .map((id) => lookUp(kind, id))
          .filter(Boolean) as Array<Entity>;

        return {
          ...detail,
          [target]:
            mode === 'add'
              ? uniqueById([...existing, ...added])
              : uniqueById(added)
        };
      }

      if (key === 'macros' && Array.isArray(value)) {
        return {
          ...detail,
          macros: value.map((macro) => {
            nextMacroId += 1;

            // Write-only: a password is never read back.
            const { value: macroValue, ...rest } = macro;

            return {
              id: macro.id ?? nextMacroId,
              ...rest,
              ...(!macro.is_password && { value: macroValue })
            };
          })
        };
      }

      if (isObject(value)) {
        return {
          ...detail,
          [key]: toDetail(
            value,
            (current[key] as Record<string, unknown> | undefined) ?? {}
          )
        };
      }

      return { ...detail, [key]: value };
    },
    {}
  );

const withoutJsonLdKeys = (detail: Record<string, unknown>): Detail =>
  Object.fromEntries(
    Object.entries(detail).filter(([key]) => !key.startsWith('@'))
  ) as Detail;

// The four templates of the specs (1 full, 2 partial, 3 locked, 4 its parent).
for (const id of [1, 2, 3, 4]) {
  store.set(id, withoutJsonLdKeys(getServiceTemplateResponse(id)));
}
nextId = 5;

// Then more, so paging, sorting, the locked filter and the parent exclusion
// have something to work on: [name, alias, parent, locked, normal interval,
// extra detail].
const extraTemplates: Array<
  [
    string,
    string | null,
    number | null,
    boolean,
    number | null,
    Record<string, unknown>?
  ]
> = [
  ['generic-active-service', 'Generic active', 2, false, 5],
  ['generic-passive-service', 'Generic passive', 2, false, null],
  ['OS-Linux-SNMP-memory', 'Memory', 2, true, 5],
  ['OS-Linux-SNMP-disk', 'Disk', 2, true, 10],
  // A child of a locked template, editable.
  ['OS-Linux-SNMP-disk-custom', 'Disk', 8, false, 15],
  // A chain 5 → 10 → 11: editing 5 must offer neither 10 nor 11 as parent.
  [
    'App-DB-MySQL-connections',
    'Connections',
    5,
    false,
    5,
    {
      categories: [{ id: 4, name: 'Database' }],
      check_options: {
        args: ['200', '300'],
        command: lookUp('commands', 8),
        macros: [
          { id: 51, is_password: false, name: 'USERNAME', value: 'centreon' },
          { id: 52, is_password: true, name: 'PASSWORD' }
        ]
      },
      graph_template: { id: 8, name: 'Memory' },
      host_templates: [{ id: 13, name: 'App-DB-MySQL' }],
      severity: { id: 2, level: 1, name: 'Critical' }
    }
  ],
  ['App-DB-MySQL-slow-queries', 'Slow queries', 10, false, 10],
  // No parent, every relation, notifications and advanced options.
  [
    'HTTP-Website',
    'Website',
    null,
    false,
    3,
    {
      advanced: {
        check_freshness: 'true',
        comment: 'Demo template with every section filled',
        event_handler: { id: 7, name: 'restart-httpd' },
        event_handler_enabled: 'true',
        freshness_threshold: 300,
        stalking_options: ['critical']
      },
      categories: [{ id: 3, name: 'Web' }],
      check_options: {
        command: lookUp('commands', 9),
        macros: [{ id: 61, is_password: false, name: 'URL', value: '/health' }]
      },
      graph_template: { id: 7, name: 'CPU' },
      host_templates: [
        { id: 11, name: 'OS-Linux-SNMP' },
        { id: 14, name: 'App-Web-Apache' }
      ],
      notifications: getNotificationsResponse(),
      severity: { id: 1, level: 2, name: 'Major' },
      traps: [
        { id: 21, name: 'linkDown', vendor: { id: 3, name: 'Generic' } },
        { id: 22, name: 'linkUp', vendor: { id: 3, name: 'Generic' } }
      ]
    }
  ],
  [
    'Ping-LAN',
    'Ping',
    2,
    false,
    1,
    { check_options: { command: lookUp('commands', 8) } }
  ]
];

extraTemplates.forEach(([name, alias, parentId, isLocked, interval, extra]) => {
  const id = nextId;

  nextId += 1;
  store.set(
    id,
    mergeDeepRight(
      {
        id,
        is_locked: isLocked,
        name,
        ...(alias && { alias }),
        ...(parentId && { template: lookUp('service_templates', parentId) }),
        ...(interval && {
          monitoring_engine: {
            icon:
              id % 3 === 0
                ? { id: 12, name: 'cpu.png', url: serviceTemplateIcon }
                : null,
            max_check_attempts: 3,
            normal_check_interval: interval,
            retry_check_interval: 1
          }
        })
      },
      extra ?? {}
    ) as Detail
  );
});

const parentId = (template: Detail): number | null =>
  ((template.template as Entity | null | undefined)?.id as number) ?? null;

// The template itself and every template inheriting from it, at any depth.
const selfAndDescendants = (id: number): Set<number> => {
  const result = new Set([id]);
  let grew = true;

  while (grew) {
    grew = false;
    for (const template of store.values()) {
      const parent = parentId(template);

      if (parent !== null && result.has(parent) && !result.has(template.id)) {
        result.add(template.id);
        grew = true;
      }
    }
  }

  return result;
};

// The parent's current name: it may have been renamed since.
const withFreshParent = (template: Detail): Detail => {
  const parent = parentId(template);

  return parent === null
    ? template
    : { ...template, template: lookUp('service_templates', parent) };
};

const toListItem = (template: Detail) => {
  const engine = (template.monitoring_engine ?? {}) as Record<string, unknown>;

  return {
    '@id': `/centreon/api/configuration/service_templates/${template.id}`,
    '@type': 'ServiceTemplate',
    alias: template.alias ?? null,
    icon: engine.icon ?? null,
    id: template.id,
    is_locked: !!template.is_locked,
    name: template.name,
    normal_check_interval: engine.normal_check_interval ?? null,
    retry_check_interval: engine.retry_check_interval ?? null,
    template: withFreshParent(template).template ?? null
  };
};

const collection = (path: string, member: Array<unknown>, total?: number) => ({
  '@context': '/centreon/api/contexts/Collection',
  '@id': `/centreon/api/configuration/${path}`,
  '@type': 'Collection',
  member,
  totalItems: total ?? member.length
});

const matches = (value: unknown, search: string | null): boolean =>
  !search ||
  String(value ?? '')
    .toLowerCase()
    .includes(search.replace(/%/g, '').toLowerCase());

const paginate = <T>(items: Array<T>, params: URLSearchParams): Array<T> => {
  const page = Number(params.get('page') ?? 1);
  const limit = Number(params.get('itemsPerPage') ?? params.get('limit') ?? 10);

  return items.slice((page - 1) * limit, page * limit);
};

const listTemplates = (params: URLSearchParams) => {
  const includeLocked = params.get('include_locked') === 'true';
  const sortEntry = [...params.entries()].find(([key]) =>
    key.startsWith('sort[')
  );
  const sortField = sortEntry?.[0].slice(5, -1) === 'alias' ? 'alias' : 'name';
  const sortOrder = sortEntry?.[1]?.toLowerCase() === 'desc' ? -1 : 1;

  const filtered = [...store.values()]
    .filter((template) => matches(template.name, params.get('name[lk]')))
    .filter((template) => matches(template.alias, params.get('alias[lk]')))
    .filter((template) => includeLocked || !template.is_locked)
    .map(toListItem)
    .sort(
      (a, b) =>
        sortOrder *
        String(a[sortField] ?? '').localeCompare(String(b[sortField] ?? ''))
    );

  return collection(
    'service_templates',
    paginate(filtered, params),
    filtered.length
  );
};

const listSelector = (kind: string, params: URLSearchParams) => {
  const excludeId = params.get('exclude_template_id');
  const excluded =
    kind === 'service_templates' && excludeId
      ? selfAndDescendants(Number(excludeId))
      : new Set<number>();
  const options =
    kind === 'service_templates'
      ? [...store.values()]
          .map(({ id, name }) => ({ id, name }))
          .sort((a, b) => a.name.localeCompare(b.name))
      : (selectors[kind] ?? []);
  const filtered = options
    .filter(({ id }) => !excluded.has(id))
    .filter((entity) => matches(entity.name, params.get('name[lk]')));

  return collection(
    `service_templates/${kind}`,
    paginate(filtered, params),
    filtered.length
  );
};

type Macro = Record<string, unknown> & { name: string };

// What a template lends to its children: its own macros, then those it
// inherits that it does not redefine, marked as inherited.
const getLentMacros = (id: number, seen = new Set<number>()): Array<Macro> => {
  const template = store.get(id);

  if (!template || seen.has(id)) {
    return [];
  }

  seen.add(id);

  const own = (
    ((template.check_options as Record<string, unknown> | undefined)?.macros as
      | Array<Macro>
      | undefined) ?? []
  ).filter((macro) => !macro.parent);
  const parent = parentId(template);
  const inherited =
    parent === null
      ? []
      : getLentMacros(parent, seen)
          .filter(({ name }) => !own.some((macro) => macro.name === name))
          .map((macro) => ({ ...macro, parent: 'template' }));

  return [...own, ...inherited];
};

const getMacros = (id: number) =>
  id === 2
    ? getParentTemplateMacrosResponse()
    : {
        '@type': 'ServiceTemplateMacrosOutput',
        id,
        macros: getLentMacros(id),
        name: templateName(id) ?? `#${id}`
      };

const duplicateName = (name: string): string => {
  const names = new Set([...store.values()].map((template) => template.name));
  let index = 1;

  while (names.has(`${name}_${index}`)) {
    index += 1;
  }

  return `${name}_${index}`;
};

interface MockResponse {
  body?: unknown;
  status: number;
}

const error = (status: number, message: string): MockResponse => ({
  body: { code: status, message: `${message} (demo mock)` },
  status
});

const notFound = error(404, 'Service template not found');

const isNameTaken = (name: unknown, exceptId?: number): boolean =>
  typeof name === 'string' &&
  [...store.values()].some(
    (template) =>
      template.id !== exceptId &&
      template.name.toLowerCase() === name.trim().toLowerCase()
  );

// A template cannot inherit from itself nor from one of its descendants.
const isParentLoop = (id: number, body: Record<string, unknown>): boolean =>
  typeof body.service_template_id === 'number' &&
  selfAndDescendants(id).has(body.service_template_id);

const createTemplate = (body: Record<string, unknown>): MockResponse => {
  if (isNameTaken(body.name)) {
    return error(409, 'The name is already used');
  }

  if (
    typeof body.service_template_id === 'number' &&
    !store.has(body.service_template_id)
  ) {
    return error(400, 'The parent template does not exist');
  }

  const id = nextId;

  nextId += 1;
  store.set(id, {
    ...toDetail(body),
    id,
    is_locked: false
  } as unknown as Detail);

  return { body: { id }, status: 201 };
};

const duplicateTemplate = (template: Detail): MockResponse => {
  const copyId = nextId;

  nextId += 1;
  store.set(copyId, {
    ...structuredClone(template),
    id: copyId,
    is_locked: false,
    name: duplicateName(template.name)
  });

  return { status: 204 };
};

const updateTemplate = (
  id: number,
  template: Detail,
  body: Record<string, unknown>
): MockResponse => {
  if (template.is_locked) {
    return error(403, 'A locked template cannot be changed');
  }

  if (isNameTaken(body.name, id)) {
    return error(409, 'The name is already used');
  }

  if (isParentLoop(id, body)) {
    return error(
      400,
      'A template cannot inherit from itself or one of its descendants'
    );
  }

  store.set(id, mergeDeepRight(template, toDetail(body, template)) as Detail);

  return { status: 204 };
};

const handle = (
  method: string,
  path: string,
  params: URLSearchParams,
  body: Record<string, unknown>
): MockResponse | null => {
  const segments = path
    .replace(/^\/configuration\/service_templates\/?/, '')
    .split('/')
    .filter(Boolean);

  if (segments.length === 0) {
    if (method === 'GET') {
      return { body: listTemplates(params), status: 200 };
    }

    if (method === 'POST') {
      return createTemplate(body);
    }

    return null;
  }

  const [first, second, third] = segments;

  // One parent template's macros, its own and those it inherits.
  if (
    first === 'service_templates' &&
    second &&
    third === 'macros' &&
    method === 'GET'
  ) {
    return store.has(Number(second))
      ? { body: getMacros(Number(second)), status: 200 }
      : notFound;
  }

  if (
    (selectors[first] || first === 'service_templates') &&
    !second &&
    method === 'GET'
  ) {
    return { body: listSelector(first, params), status: 200 };
  }

  const id = Number(first);

  if (Number.isNaN(id)) {
    return null;
  }

  const template = store.get(id);

  if (!template) {
    return notFound;
  }

  if (second === '_duplicate' && method === 'POST') {
    return duplicateTemplate(template);
  }

  if (second) {
    return null;
  }

  switch (method) {
    case 'GET':
      return {
        body: {
          '@context': '/centreon/api/contexts/ServiceTemplate',
          '@id': `/centreon/api/configuration/service_templates/${id}`,
          '@type': 'ServiceTemplate',
          ...withFreshParent(template)
        },
        status: 200
      };
    case 'PATCH':
      return updateTemplate(id, template, body);
    case 'DELETE':
      if (template.is_locked) {
        return error(403, 'A locked template cannot be deleted');
      }

      store.delete(id);

      return { status: 204 };
    default:
      return null;
  }
};

const realFetch = window.fetch.bind(window);

window.fetch = async (input, init): Promise<Response> => {
  const request = new Request(input, init);
  const url = new URL(request.url, window.location.origin);
  const apiPath = url.pathname.match(
    /\/api\/(configuration\/service_templates(\/.*)?)$/
  );

  // `./api/latest/configuration/service_templates` is the Core API, which exists.
  if (!apiPath || url.pathname.includes('/api/latest/')) {
    return realFetch(input, init);
  }

  const text = await request.clone().text();
  const body = text ? JSON.parse(text) : {};
  const response = handle(
    request.method,
    `/${apiPath[1]}`,
    url.searchParams,
    body
  );

  if (!response) {
    return realFetch(input, init);
  }

  await new Promise((resolve) => setTimeout(resolve, latency));

  // biome-ignore lint/suspicious/noConsole: says the page reads made-up data.
  console.info(
    `[service templates demo mock] ${request.method} ${url.pathname}${url.search} → ${response.status}`
  );

  return new Response(
    response.body === undefined ? null : JSON.stringify(response.body),
    {
      headers: { 'Content-Type': 'application/json' },
      status: response.status
    }
  );
};

// The permission the backend does not expose yet: without it the page is
// read-only, even for an administrator.
axios.interceptors.response.use((response) => {
  if (response.config.url?.includes('/users/acl/permissions')) {
    return {
      ...response,
      data: { ...response.data, configuration_service_template_write: true }
    };
  }

  return response;
});
