import { JsonDecoder } from 'ts.data.json';

import type {
  HostGroupHealth,
  HostHealth,
  HostStatus,
  ProblemCount,
  ProblemStatus,
  ServiceCounts,
  ServiceProblem,
  Severity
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

const severityDecoder = JsonDecoder.oneOf<Severity>(
  [
    JsonDecoder.isExactly('critical'),
    JsonDecoder.isExactly('warning'),
    JsonDecoder.isExactly('unknown'),
    JsonDecoder.isExactly('pending'),
    JsonDecoder.isExactly('ok')
  ],
  'Severity'
);

const hostHealthDecoder = JsonDecoder.object<HostHealth>(
  {
    affectedServices: JsonDecoder.number,
    color: severityDecoder,
    id: JsonDecoder.number,
    isAcknowledged: JsonDecoder.boolean,
    isHostDown: JsonDecoder.boolean,
    isInDowntime: JsonDecoder.boolean,
    isPollerRunning: JsonDecoder.boolean,
    name: JsonDecoder.string,
    problems: JsonDecoder.array(serviceProblemDecoder, 'ServiceProblems'),
    services: serviceCountsDecoder,
    status: hostStatusDecoder
  },
  'HostHealth',
  {
    affectedServices: 'affected_services',
    isAcknowledged: 'is_acknowledged',
    isHostDown: 'is_host_down',
    isInDowntime: 'is_in_downtime',
    isPollerRunning: 'is_poller_running'
  }
);

const hostCountsDecoder = JsonDecoder.object<Record<Severity, number>>(
  {
    critical: JsonDecoder.number,
    ok: JsonDecoder.number,
    pending: JsonDecoder.number,
    unknown: JsonDecoder.number,
    warning: JsonDecoder.number
  },
  'HostCounts'
);

const hostGroupHealthDecoder = JsonDecoder.object<HostGroupHealth>(
  {
    hostCounts: hostCountsDecoder,
    hosts: JsonDecoder.array(hostHealthDecoder, 'HostHealths'),
    hostsOnStoppedPoller: JsonDecoder.number,
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    totalHosts: JsonDecoder.number
  },
  'HostGroupHealth',
  {
    hostCounts: 'host_counts',
    hostsOnStoppedPoller: 'hosts_on_stopped_poller',
    totalHosts: 'total_hosts'
  }
);

// The unpaginated JSON-LD collection, or the public page's bare member list:
// its members either way.
export const hostGroupHealthListDecoder = JsonDecoder.object<{
  member: Array<HostGroupHealth>;
}>(
  { member: JsonDecoder.array(hostGroupHealthDecoder, 'HostGroupHealths') },
  'HostGroupHealthList'
).map(({ member }) => member);
