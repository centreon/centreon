export type ColorMode = 'manual' | 'random';

export type Scope = 'all' | 'service';

export interface CurveService {
  hostId: number;
  hostName: string;
  serviceId: number;
  serviceName: string;
}

// A service as the selector offers it: one id for the pair, and the name the
// field shows.
export interface ServiceOption extends CurveService {
  id: string;
  name: string;
}

export interface LegendValues {
  average: boolean;
  maximum: boolean;
  minimum: boolean;
}

// A curve as the API reads it, keys in camelCase.
export interface Curve {
  areaColor: string | null;
  colorMode: ColorMode;
  comment: string | null;
  id: number;
  isDefault: boolean;
  isFilled: boolean;
  isInverted: boolean;
  isStacked: boolean;
  legend: string | null;
  legendValues: LegendValues;
  lineColor: string | null;
  metricName: string;
  name: string;
  order: number | null;
  roundMinMax: boolean;
  service: CurveService | null;
  transparency: number;
}

export interface FormValues {
  areaColor: string;
  colorMode: ColorMode;
  comment: string;
  isDefault: boolean;
  isFilled: boolean;
  isInverted: boolean;
  isStacked: boolean;
  legend: string;
  lineColor: string;
  metricName: string;
  name: string;
  // Empty while the field is.
  order: number | '';
  roundMinMax: boolean;
  scope: Scope;
  service: ServiceOption | null;
  showAverage: boolean;
  showMaximum: boolean;
  showMinimum: boolean;
  transparency: number | '';
  // Whether the curve opened is the default one, which cannot be unset.
  wasDefault: boolean;
}

// The settings a hidden field holds are left out when the API would refuse
// them: they are then left as they are.
export interface Payload {
  area_color?: string | null;
  color_mode: ColorMode;
  comment: string | null;
  is_default?: true;
  is_filled: boolean;
  is_inverted: boolean;
  is_stacked: boolean;
  legend: string | null;
  legend_values: LegendValues;
  line_color?: string | null;
  metric_name: string;
  name: string;
  order?: number | null;
  round_min_max: boolean;
  service: { host_id: number; service_id: number } | null;
  transparency?: number;
}

export interface Filters {
  metric_name: string;
  name: string;
}
