interface MetricFixture {
  critical_high_threshold: number | null;
  current_value: number | null;
  id: number;
  max: number | null;
  min: number | null;
  name: string;
  unit: string;
  warning_high_threshold: number | null;
}

interface ServiceFixture {
  acknowledged?: boolean;
  downtime?: boolean;
  information?: string;
  metrics?: Array<MetricFixture>;
  name: string;
  severity?: number;
}

export interface HostFixture {
  acknowledged?: boolean;
  alias?: string;
  id: number;
  name: string;
  services?: Array<ServiceFixture>;
  severity?: number;
}

export const metric = (
  name: string,
  value: number | null,
  {
    critical = null,
    max = null,
    unit = '',
    warning = null
  }: {
    critical?: number | null;
    max?: number | null;
    unit?: string;
    warning?: number | null;
  } = {}
): MetricFixture => ({
  critical_high_threshold: critical,
  current_value: value,
  id: 1,
  max,
  min: 0,
  name,
  unit,
  warning_high_threshold: warning
});

const percent = (
  name: string,
  value: number,
  thresholds: { critical?: number; warning?: number } = {}
): MetricFixture => metric(name, value, { max: 100, unit: '%', ...thresholds });

const interfaces = (names: Array<string>): Array<MetricFixture> =>
  names.flatMap((name, index) => [
    metric(`${name}#interface.traffic.in.bitspersecond`, index * 1e6, {
      max: 1e9,
      unit: 'b/s'
    }),
    metric(`${name}#interface.traffic.out.bitspersecond`, index * 2e6, {
      max: 1e9,
      unit: 'b/s'
    })
  ]);

const range = (count: number, prefix: string): Array<string> =>
  Array.from({ length: count }, (_, index) => `${prefix}${index + 1}`);

export const switchHost: HostFixture = {
  id: 1,
  name: 'sw-core-01',
  services: [
    {
      information:
        "CRITICAL: Interface 'Gi0/18' Status : down (admin: up) - WARNING: Interface 'Gi0/2' In Error : 3%",
      metrics: interfaces(range(48, 'Gi0/')),
      name: 'Interfaces',
      severity: 1
    },
    { metrics: [percent('total_cpu_avg', 21)], name: 'Cpu' }
  ]
};

export const routerHost: HostFixture = {
  id: 2,
  name: 'rtr-par-01',
  services: [
    {
      metrics: [metric('traffic_in', 87e7, { max: 1e9, unit: 'b/s' })],
      name: 'Traffic-WAN-2',
      severity: 2
    },
    {
      metrics: [metric('traffic_in', 31e7, { max: 1e9, unit: 'b/s' })],
      name: 'Traffic-WAN-1'
    },
    { metrics: interfaces(['Gi0/0', 'Gi0/1']), name: 'Interfaces' },
    { name: 'Bgp-Peers' }
  ]
};

export const firewallHost: HostFixture = {
  id: 3,
  name: 'fw-par-01',
  services: [
    { metrics: interfaces(range(6, 'port')), name: 'Interfaces' },
    { metrics: [metric('sessions.active.count', 48210)], name: 'Sessions' }
  ]
};

export const serverHost: HostFixture = {
  id: 4,
  name: 'srv-db-01',
  services: [
    { metrics: [percent('total_cpu_avg', 71)], name: 'Cpu' },
    {
      metrics: [
        metric('memory.usage.bytes', 83, { max: 100, unit: 'B' }),
        metric('memory.free.bytes', 17, { max: 100, unit: 'B' })
      ],
      name: 'Memory',
      severity: 2
    },
    {
      information: "CRITICAL: Storage '/data' Used: 96%",
      metrics: [
        ['/', 52],
        ['/backup', 82],
        ['/boot', 30],
        ['/data', 96],
        ['/home', 40]
      ].map(([name, value]) =>
        metric(`${name}#storage.space.usage.bytes`, value as number, {
          critical: 90,
          max: 100,
          unit: 'B',
          warning: 80
        })
      ),
      name: 'Disks',
      severity: 1
    }
  ]
};

export const vcenterHost: HostFixture = {
  id: 5,
  name: 'vcenter-demo',
  services: [
    { name: 'Datacenter-Alarm-Paris' },
    { name: 'Vm-Tools-Global' },
    ...[30, 35, 47, 88, 68].map((value, index) => ({
      metrics: [
        metric('used', value * 1e9, { max: 1e11, unit: 'B' }),
        metric('free', (100 - value) * 1e9, { max: 1e11, unit: 'B' }),
        percent('used_prct', value)
      ],
      name: `Datastore-Usage-DS-PAR-0${index + 1}`,
      severity: value > 80 ? 2 : 5
    }))
  ]
};

export const esxHost: HostFixture = {
  id: 6,
  name: 'esx-par-01',
  services: [
    {
      metrics: [
        percent('cpu_total', 33.2),
        metric('cpu_total_MHz', 2460, { max: 4588, unit: 'MHz' }),
        percent('cpu_0', 51),
        percent('cpu_1', 45)
      ],
      name: 'Esx-Cpu'
    },
    {
      metrics: [metric('used', 2.5e9, { max: 4.3e9, unit: 'B' })],
      name: 'Esx-Memory'
    },
    {
      metrics: [
        metric('poweredon', 7, { max: 9 }),
        metric('poweredoff', 2, { max: 9 }),
        metric('suspended', 0, { max: 9 })
      ],
      name: 'Esx-Vm-Count'
    },
    ...[0, 1].map((nic) => ({
      metrics: [
        metric('host_traffic_in', 3e7, { unit: 'b/s' }),
        metric('traffic_in', 3e7, { max: 1e10, unit: 'b/s' }),
        metric('traffic_out', 5e7, { max: 1e10, unit: 'b/s' })
      ],
      name: `Nic-Traffic-vmnic${nic}`
    })),
    { name: 'Datastore-Latency-DS-PAR-01' }
  ]
};

export const vmHost = (id: number, name: string): HostFixture => ({
  id,
  name,
  services: [{ name: 'Vm-Status' }, { name: 'Vm-Tools' }]
});

export const podHost: HostFixture = {
  id: 7,
  name: 'mac-mini-docker',
  services: [
    {
      metrics: [
        metric('containers_running', 25),
        metric('containers_stopped', 36)
      ],
      name: 'Docker-Node-Status'
    }
  ]
};

export const podWithContainersHost: HostFixture = {
  id: 8,
  name: 'cart-7f9c',
  services: [
    {
      information: "WARNING: Container 'worker' restarts: 14",
      metrics: ['api', 'proxy', 'worker'].map((name) =>
        metric(`${name}#container.restarts.count`, 0)
      ),
      name: 'Pod-Containers',
      severity: 2
    }
  ]
};

export const accessPointHost: HostFixture = {
  id: 9,
  name: 'wifi-hall-02',
  services: [{ metrics: [metric('ap.clients.count', 42)], name: 'Clients' }]
};

export const antennaHost: HostFixture = {
  id: 10,
  name: 'antenna-roof',
  services: [
    { metrics: [metric('signal', -61, { unit: 'dBm' })], name: 'Signal' }
  ]
};

export const otherHost: HostFixture = {
  id: 11,
  name: '192.168.68.58',
  services: [{ name: 'Ping' }]
};

export const allHosts: Array<HostFixture> = [
  accessPointHost,
  antennaHost,
  esxHost,
  firewallHost,
  otherHost,
  podHost,
  podWithContainersHost,
  routerHost,
  serverHost,
  switchHost,
  vcenterHost,
  vmHost(20, 'web-01'),
  vmHost(21, 'web-02')
];

// One host of each type added after the first ones, with what it measures.
export const firstWaveHosts: Array<HostFixture> = [
  {
    name: 'lb-web-01',
    services: [
      {
        information: "CRITICAL: Member 'web-03' is down",
        metrics: ['web-01', 'web-02', 'web-03', 'web-04'].map((name, index) =>
          percent(`${name}#member.load.percentage`, [34, 31, 0, 35][index])
        ),
        name: 'Pool-Members',
        severity: 1
      },
      { metrics: [metric('sessions.count', 2140)], name: 'Sessions' }
    ]
  },
  {
    name: 'sql-prod-01',
    services: [
      {
        metrics: [metric('queries.slow', 37)],
        name: 'Slow-Queries',
        severity: 2
      },
      { metrics: [metric('connections', 142)], name: 'Connections' },
      { metrics: [percent('used', 68)], name: 'Tablespace' }
    ]
  },
  {
    name: 'nas-par-01',
    services: [1, 2, 3, 4, 5].map((disk) => ({
      metrics: [percent('used', 70)],
      name: `Disk-${disk}`,
      severity: disk === 3 ? 1 : 5
    }))
  },
  {
    name: 'ups-par-01',
    services: [
      {
        metrics: [
          percent('battery.charge.remaining.percent', 62),
          metric('battery.charge.remaining.minutes', 31)
        ],
        name: 'Battery-Status',
        severity: 2
      },
      { metrics: [percent('line.load.percentage', 42)], name: 'Output-Lines' }
    ]
  },
  {
    name: 'rack-a3',
    services: ['Pdu-A', 'Pdu-B', 'Door', 'Temperature', 'Fan-1', 'Fan-2'].map(
      (name, index) => ({ name, severity: index === 3 ? 2 : 5 })
    )
  },
  {
    name: 'pc-design-04',
    services: [
      { metrics: [percent('cpu', 38)], name: 'Cpu' },
      { metrics: [percent('used', 61)], name: 'Memory' }
    ]
  },
  {
    name: 'laptop-sales-12',
    services: [
      { metrics: [percent('cpu', 22)], name: 'Cpu' },
      { metrics: [percent('battery', 14)], name: 'Battery', severity: 2 }
    ]
  },
  {
    name: 'printer-02',
    services: [
      {
        information: "CRITICAL: Marker supply 'black' : 8%",
        metrics: [
          ['cyan', 70],
          ['magenta', 55],
          ['yellow', 40],
          ['black', 8]
        ].map(([name, value]) =>
          percent(`${name}#marker.supply.usage`, value as number)
        ),
        name: 'Marker-Supply',
        severity: 1
      }
    ]
  },
  {
    name: 'phone-2041',
    services: [{ metrics: [metric('rta', 4, { unit: 'ms' })], name: 'Ping' }]
  },
  {
    name: 'cam-dock-01',
    services: [
      { metrics: [metric('fps', 25, { unit: 'fps' })], name: 'Stream' }
    ]
  },
  {
    name: 'plc-line-02',
    services: range(20, 'Output-').map((name, index) => ({
      name,
      severity: index === 8 ? 1 : 5
    }))
  },
  {
    name: 'pump-03',
    services: [
      { metrics: [metric('pressure', 4.2, { unit: 'bar' })], name: 'Pressure' }
    ]
  },
  {
    name: 'tank-north',
    services: [{ metrics: [percent('level', 23)], name: 'Level', severity: 2 }]
  },
  {
    name: 'sensor-cold-01',
    services: [
      {
        metrics: [metric('temperature', 7.8, { unit: 'C' })],
        name: 'Temperature',
        severity: 1
      },
      { metrics: [percent('humidity', 61)], name: 'Humidity' }
    ]
  },
  {
    name: 'charger-07',
    services: [
      { metrics: [metric('power', 22, { unit: 'kW' })], name: 'Power' },
      { metrics: [percent('charge', 64)], name: 'Charge' }
    ]
  },
  {
    name: 'car-18',
    services: [{ metrics: [percent('fuel', 62)], name: 'Fuel' }]
  },
  {
    name: 'truck-07',
    services: [
      { metrics: [percent('fuel', 48)], name: 'Fuel' },
      {
        metrics: [metric('temperature', -14, { unit: 'C' })],
        name: 'Cargo',
        severity: 1
      }
    ]
  },
  {
    name: 'ship-aurora',
    services: [
      { metrics: [metric('speed', 14.2, { unit: 'kn' })], name: 'Speed' },
      { metrics: [percent('fuel', 71)], name: 'Fuel' }
    ]
  },
  { name: 'pos-store-03', services: [{ name: 'Ping' }], severity: 1 },
  {
    name: 'atm-lyon-02',
    services: [
      {
        information: "WARNING: Cassette '3' : 12%",
        metrics: [80, 55, 12, 40].map((value, index) =>
          percent(`${index + 1}#cassette.level`, value)
        ),
        name: 'Cassettes',
        severity: 2
      }
    ]
  },
  {
    name: 'machine-09',
    services: [
      { metrics: [percent('level', 72)], name: 'Fill' },
      { metrics: [metric('speed', 1450, { unit: 'rpm' })], name: 'Motor' }
    ]
  }
].map((host, index) => ({ ...host, id: 101 + index }));

const listing = (result: Array<unknown>, total = result.length) => ({
  meta: { limit: 1000, page: 1, search: {}, sort_by: {}, total },
  result
});

const status = (severity = 5) => ({
  code: 0,
  name: 'STATUS',
  severity_code: severity
});

export const hostsResponse = (hosts: Array<HostFixture>, total?: number) =>
  listing(
    hosts.map(({ acknowledged, alias, id, name, severity }) => ({
      alias: alias ?? name,
      icon: null,
      id,
      information: 'OK',
      is_acknowledged: acknowledged ?? false,
      is_in_downtime: false,
      name,
      parent: null,
      status: status(severity),
      type: 'host',
      uuid: `h${id}`
    })),
    total
  );

const getServiceId = (hostId: number, index: number): number =>
  hostId * 100 + index;

export const servicesResponse = (hosts: Array<HostFixture>) =>
  listing(
    hosts.flatMap(({ id, services = [] }) =>
      services.map(
        ({ acknowledged, downtime, information, name, severity }, index) => ({
          id: getServiceId(id, index),
          information: information ?? 'OK',
          is_acknowledged: acknowledged ?? false,
          is_in_downtime: downtime ?? false,
          name,
          parent: { id, name: 'host' },
          status: status(severity),
          type: 'service'
        })
      )
    )
  );

export const metricsResponse = (hosts: Array<HostFixture>) =>
  listing(
    hosts.flatMap(({ id, name: parentName, services = [] }) =>
      services.flatMap(({ metrics, name }, index) =>
        metrics
          ? [
              {
                id: getServiceId(id, index),
                metrics,
                name,
                parent_name: parentName,
                uuid: `h${id}-s${getServiceId(id, index)}`
              }
            ]
          : []
      )
    )
  );
