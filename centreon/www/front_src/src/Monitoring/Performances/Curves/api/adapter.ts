import { defaultTransparency } from '../Form/defaultValues';
import type { FormValues, Payload } from '../models';
import { isHexColor } from '../utils';

// Nothing typed is null for the API, never an empty string.
const toNullableText = (value: string): string | null => value.trim() || null;

const isIntegerBetween = (value: unknown, min: number, max: number): boolean =>
  typeof value === 'number' &&
  Number.isInteger(value) &&
  value >= min &&
  value <= max;

// A field the form hides is not validated: left out when the API would refuse
// what it holds, so that the stored setting stays as it is.
const unlessHiddenAndInvalid = <Key extends keyof Payload>(
  key: Key,
  value: Payload[Key],
  { isShown, isValid }: { isShown: boolean; isValid: boolean }
): Partial<Pick<Payload, Key>> =>
  isShown || isValid ? ({ [key]: value } as Pick<Payload, Key>) : {};

export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  ...unlessHiddenAndInvalid('area_color', toNullableText(values.areaColor), {
    isShown: values.isFilled,
    isValid: !values.areaColor.trim() || isHexColor(values.areaColor)
  }),
  color_mode: values.colorMode,
  comment: toNullableText(values.comment),
  // Only sent to make the curve the default: left out otherwise, so that a
  // form opened before another curve took it over does not take it back.
  ...(values.isDefault && !values.wasDefault ? { is_default: true } : {}),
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
  ...unlessHiddenAndInvalid('line_color', toNullableText(values.lineColor), {
    isShown: values.colorMode === 'manual',
    isValid: !values.lineColor.trim() || isHexColor(values.lineColor)
  }),
  metric_name: values.metricName.trim(),
  name: values.name.trim(),
  ...unlessHiddenAndInvalid(
    'order',
    values.order === '' ? null : values.order,
    {
      isShown: values.isStacked,
      isValid: values.order === '' || isIntegerBetween(values.order, 1, 100)
    }
  ),
  round_min_max: values.roundMinMax,
  service:
    values.scope === 'service' && values.service
      ? {
          host_id: values.service.hostId,
          service_id: values.service.serviceId
        }
      : null,
  // Only asked for a filled curve: any other keeps the engine's default.
  ...unlessHiddenAndInvalid(
    'transparency',
    values.transparency === '' ? defaultTransparency : values.transparency,
    {
      isShown: values.isFilled,
      isValid:
        values.transparency === '' ||
        isIntegerBetween(values.transparency, 1, 100)
    }
  )
});
