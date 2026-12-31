export const centralId = 1;

const now = Date.now();
const fiveMinutes = 5 * 60 * 1000;
const count = 48;

// a wave around the value; the last step is not measured yet
const wave = (value: number): Array<number | null> =>
  Array.from({ length: count }, (_, index) =>
    index === count - 1 ? null : value * (1 + Math.sin(index / 5) / 4)
  );
const steady = (value: number): Array<number | null> =>
  Array.from({ length: count }, (_, index) =>
    index === count - 1 ? null : value
  );

const chart = (
  name: string,
  metrics: Record<string, Array<number | null>>
): object => ({
  metrics: Object.entries(metrics).map(([metric, values]) => ({
    name: metric,
    values
  })),
  name
});

const duration = { average: wave(0.6), max: wave(2.4), min: wave(0.1) };
const checked = (value: number): Record<string, Array<number | null>> => ({
  last_5_minutes: steady(value),
  last_15_minutes: steady(value + 4),
  last_hour: steady(value + 6),
  last_minute: wave(value / 5)
});

export const centralStatistics = {
  charts: [
    chart('host_check_latency', { ...duration, average: steady(0.254) }),
    chart('service_check_latency', { ...duration, average: steady(1.5) }),
    chart('host_check_execution_time', duration),
    chart('service_check_execution_time', duration),
    chart('hosts_checked', checked(1234.4)),
    chart('services_checked', checked(56)),
    chart('host_statuses', {
      down: steady(2),
      unreachable: steady(1),
      up: steady(40)
    }),
    chart('service_statuses', {
      critical: steady(3),
      ok: steady(200),
      unknown: steady(1),
      warning: steady(5)
    }),
    chart('command_buffer', {
      in_use: wave(3),
      max_used: steady(12),
      total_available: steady(4096)
    })
  ],
  poller_id: centralId,
  poller_name: 'Central',
  times: Array.from({ length: count }, (_, index) =>
    new Date(now - (count - 1 - index) * fiveMinutes).toISOString()
  )
};
