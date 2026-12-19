import { JsonDecoder } from 'ts.data.json';

import type {
  HostGroupHealth,
  HostHealth,
  HostStatus,
  ProblemCount,
  ProblemStatus,
  ServiceCounts,
  ServiceProblem
} from '../models';

const problemCountDecoder = JsonDecoder.object<ProblemCount>(
  {
    handled: JsonDecoder.number,
    unhandled: JsonDecoder.number
  },
  'ProblemCount'
);

const serviceCountsDecoder = JsonDecoder.object<ServiceCounts>(
  {
    critical: problemCountDecoder,
    ok: JsonDecoder.number,
    pending: JsonDecoder.number,
    total: JsonDecoder.number,
    unknown: problemCountDecoder,
    warning: problemCountDecoder
  },
  'ServiceCounts'
);

const problemStatusDecoder = JsonDecoder.oneOf<ProblemStatus>(
  [
    JsonDecoder.isExactly('warning'),
    JsonDecoder.isExactly('critical'),
    JsonDecoder.isExactly('unknown')
  ],
  'ProblemStatus'
);

const hostStatusDecoder = JsonDecoder.oneOf<HostStatus>(
  [
    JsonDecoder.isExactly('up'),
    JsonDecoder.isExactly('down'),
    JsonDecoder.isExactly('unreachable'),
    JsonDecoder.isExactly('pending')
  ],
  'HostStatus'
);

const serviceProblemDecoder = JsonDecoder.object<ServiceProblem>(
  {
    isAcknowledged: JsonDecoder.boolean,
    isInDowntime: JsonDecoder.boolean,
    name: JsonDecoder.string,
    status: problemStatusDecoder
  },
  'ServiceProblem',
  { isAcknowledged: 'is_acknowledged', isInDowntime: 'is_in_downtime' }
);

const hostHealthDecoder = JsonDecoder.object<HostHealth>(
  {
    id: JsonDecoder.number,
    isAcknowledged: JsonDecoder.boolean,
    isInDowntime: JsonDecoder.boolean,
    name: JsonDecoder.string,
    problems: JsonDecoder.array(serviceProblemDecoder, 'ServiceProblems'),
    services: serviceCountsDecoder,
    status: hostStatusDecoder
  },
  'HostHealth',
  { isAcknowledged: 'is_acknowledged', isInDowntime: 'is_in_downtime' }
);

const hostGroupHealthDecoder = JsonDecoder.object<HostGroupHealth>(
  {
    hosts: JsonDecoder.array(hostHealthDecoder, 'HostHealths'),
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    totalHosts: JsonDecoder.number
  },
  'HostGroupHealth',
  { totalHosts: 'total_hosts' }
);

// The JSON-LD collection, not paginated: its members only.
export const hostGroupHealthListDecoder = JsonDecoder.object<{
  member: Array<HostGroupHealth>;
}>(
  { member: JsonDecoder.array(hostGroupHealthDecoder, 'HostGroupHealths') },
  'HostGroupHealthList'
).map(({ member }) => member);
