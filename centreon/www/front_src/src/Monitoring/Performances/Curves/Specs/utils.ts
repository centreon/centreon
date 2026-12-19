// What the API answers, in the shape it answers it: snake_case keys, unset
// values left out.
const toCollection = (member: Array<object>, totalItems = member.length) => ({
  '@context': '/centreon/api/contexts/GraphCurve',
  '@id': '/centreon/api/configuration/graph_curves',
  '@type': 'Collection',
  member,
  totalItems
});

const legendValues = { average: true, maximum: false, minimum: false };

// The default curve: every metric no other curve matches. No legend.
export const defaultCurve = {
  '@id': '/centreon/api/configuration/graph_curves/1',
  color_mode: 'manual',
  id: 1,
  is_default: true,
  is_filled: false,
  is_inverted: false,
  is_stacked: false,
  legend_values: legendValues,
  line_color: '#2B7BE4',
  metric_name: 'default',
  name: 'Fallback',
  round_min_max: false,
  transparency: 80
};

// One service's curve, filled and stacked.
export const serviceCurve = {
  '@id': '/centreon/api/configuration/graph_curves/2',
  area_color: '#A5D6A7',
  color_mode: 'manual',
  comment: 'Inbound traffic of the WAN link',
  id: 2,
  is_default: false,
  is_filled: true,
  is_inverted: false,
  is_stacked: true,
  legend: 'Inbound',
  legend_values: { average: true, maximum: true, minimum: true },
  line_color: '#4CAF50',
  metric_name: 'traffic_in*',
  name: 'Traffic in',
  order: 2,
  round_min_max: true,
  service: {
    host_id: 10,
    host_name: 'router-01',
    service_id: 20,
    service_name: 'Interfaces'
  },
  transparency: 60
};

// A curve for every service, in a random colour, drawn below the axis.
export const randomCurve = {
  '@id': '/centreon/api/configuration/graph_curves/3',
  color_mode: 'random',
  id: 3,
  is_default: false,
  is_filled: false,
  is_inverted: true,
  is_stacked: false,
  legend: 'Loss',
  legend_values: legendValues,
  metric_name: 'pl',
  name: 'Packet loss',
  round_min_max: false,
  transparency: 80
};

export const curves = [defaultCurve, serviceCurve, randomCurve];

export const curvesResponse = toCollection(curves);

export const emptyCurvesResponse = toCollection([]);

// The storage holds names a curve cannot be saved with: never suggested.
export const unusableMetricNames = ['disk[1', 'temp<sensor>'];

export const metricNamesResponse = toCollection([
  { name: 'rta' },
  { name: 'pl' },
  { name: 'traffic_in' },
  ...unusableMetricNames.map((name) => ({ name }))
]);

// As the services selector answers: named after their host.
export const servicesResponse = toCollection([
  {
    host: { id: 10, name: 'router-01' },
    id: 20,
    name: 'router-01 / Interfaces'
  },
  { host: { id: 11, name: 'web-01' }, id: 31, name: 'web-01 / Ping' }
]);
