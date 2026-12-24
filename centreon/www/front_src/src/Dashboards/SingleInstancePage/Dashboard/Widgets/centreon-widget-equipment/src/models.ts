import type { CommonWidgetProps, DataWithoutMetrics } from '../../models';

export type Severity = 'ok' | 'warning' | 'critical' | 'unknown' | 'pending';

// Handled problems are told apart from the ones still to look at.
export type Condition = Severity | 'acknowledged' | 'downtime';

export type EquipmentType =
  | 'switch'
  | 'router'
  | 'firewall'
  | 'server'
  | 'pod'
  | 'vm'
  | 'esx'
  | 'vcenter'
  | 'accessPoint'
  | 'antenna'
  | 'other';

export interface Metric {
  criticalHighThreshold: number | null;
  currentValue: number | null;
  max: number | null;
  name: string;
  unit: string | null;
  warningHighThreshold: number | null;
}

export interface MonitoredResource {
  id: number;
  information?: string | null;
  isAcknowledged?: boolean;
  isInDowntime?: boolean;
  name: string;
  status: Severity;
}

export interface Host extends MonitoredResource {
  alias?: string | null;
  iconName?: string;
}

export interface Service extends MonitoredResource {
  hostId?: number;
}

export interface ServiceMetrics {
  id: number;
  metrics: Array<Metric>;
}

export interface MonitoredService extends Service {
  metrics: Array<Metric>;
}

// One element of the equipment that the monitoring tells about.
export interface Part {
  condition: Condition;
  label: string;
  // 0 to 100, undefined when it is not measured
  usage?: number;
}

export interface VmCounts {
  off: number;
  on: number;
}

export interface Parts {
  clients?: number;
  containers: Array<Part>;
  cpu?: Part;
  disks: Array<Part>;
  memory?: Part;
  ports: Array<Part>;
  sessions?: number;
  signal?: { unit: string; value: number };
  vms?: VmCounts;
}

export interface Equipment {
  condition: Condition;
  host: Host;
  parts: Parts;
  // The first problems to tell, the most severe first.
  problems: Array<MonitoredService>;
  services: Array<MonitoredService>;
  type: EquipmentType;
}

export interface PanelOptions {
  equipmentType?: EquipmentType | 'auto';
  refreshInterval: 'default' | 'custom' | 'manual';
  refreshIntervalCustom?: number;
}

export interface WidgetProps extends CommonWidgetProps<PanelOptions> {
  panelData: DataWithoutMetrics;
  panelOptions: PanelOptions;
}
