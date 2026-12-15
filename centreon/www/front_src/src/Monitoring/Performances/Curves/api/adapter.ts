import { defaultTransparency } from '../Form/defaultValues';
import type { FormValues, Payload } from '../models';

// Nothing typed is null for the API, never an empty string.
const toNullableText = (value: string): string | null => value.trim() || null;

export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  area_color: toNullableText(values.areaColor),
  color_mode: values.colorMode,
  comment: toNullableText(values.comment),
  is_default: values.isDefault,
  is_filled: values.isFilled,
  is_inverted: values.isInverted,
  is_stacked: values.isStacked,
  // The default curve has no legend: the metric name is shown.
  legend: values.isDefault ? null : toNullableText(values.legend),
  legend_values: {
    average: values.showAverage,
    maximum: values.showMaximum,
    minimum: values.showMinimum
  },
  line_color: toNullableText(values.lineColor),
  metric_name: values.metricName.trim(),
  name: values.name.trim(),
  order: values.order === '' ? null : values.order,
  round_min_max: values.roundMinMax,
  service:
    values.scope === 'service' && values.service
      ? {
          host_id: values.service.hostId,
          service_id: values.service.serviceId
        }
      : null,
  // Only asked for a filled curve: any other keeps the engine's default.
  transparency:
    values.transparency === '' ? defaultTransparency : values.transparency
});
