import type { TFunction } from 'i18next';
import { useTranslation } from 'react-i18next';
import { array, bool, date, mixed, object, type Schema, string } from 'yup';

import {
  labelCommentTooLong,
  labelRequired
} from '../../shared/translatedLabels';
import { commentMaxLength } from '../../shared/utils';
import type { DowntimeFormValues } from '../models';
import {
  labelDurationFitsWindow,
  labelDurationPositive,
  labelEndAfterStart,
  labelEndBefore2100,
  labelEndInFuture,
  labelInvalidDate,
  labelTargetsRequired
} from '../translatedLabels';
import { getWindowSeconds, toSeconds, toSentTime } from '../utils';

type Targets = Pick<
  DowntimeFormValues,
  'hostGroups' | 'hosts' | 'pollers' | 'serviceGroups' | 'services'
>;

const targetFields: Array<keyof Targets> = [
  'hosts',
  'services',
  'hostGroups',
  'serviceGroups',
  'pollers'
];

// At least one target, of any kind: checked on every target field, as a user
// allowed to schedule downtimes on hosts only is offered the host ones only.
const hasTarget = (targets: Targets): boolean =>
  targetFields.some((field) => (targets[field]?.length ?? 0) > 0);

const isValidDate = (value: unknown): value is Date =>
  value instanceof Date && !Number.isNaN(value.getTime());

// The engine refuses a downtime ending in 2100 or later, whatever the zone.
const endTimeLimit = Date.UTC(2100, 0, 1);

// What the API checks too: it stays the authority, this only spares a request
// it would refuse. A plain function, which tests call directly; the end being
// to come is checked against the clock at each validation.
export const getValidationSchema = (
  t: TFunction
): Schema<DowntimeFormValues> => {
  const targetSchema = array().test(
    'targets',
    t(labelTargetsRequired),
    (_, { parent }) => hasTarget(parent as Targets)
  );

  const dateSchema = date()
    .nullable()
    .typeError(t(labelInvalidDate))
    .required(t(labelRequired));

  return object({
    comment: string()
      .trim()
      .required(t(labelRequired))
      .max(commentMaxLength, t(labelCommentTooLong, { max: commentMaxLength })),
    duration: mixed().when('kind', ([kind], schema) =>
      kind === 'flexible'
        ? object({
            unit: string().required(),
            value: mixed().test(
              'positive',
              t(labelDurationPositive),
              (value) => Number.isInteger(value) && (value as number) > 0
            )
          }).test(
            'window',
            t(labelDurationFitsWindow),
            (duration, { parent }) => {
              const windowSeconds = getWindowSeconds(
                parent.startTime,
                parent.endTime
              );

              // Left to the dates and the value to report what they miss.
              return (
                Number.isNaN(windowSeconds) ||
                toSeconds(duration as DowntimeFormValues['duration']) <=
                  windowSeconds
              );
            }
          )
        : schema
    ),
    endTime: dateSchema
      .test('after-start', t(labelEndAfterStart), (endTime, { parent }) =>
        isValidDate(parent.startTime) && isValidDate(endTime)
          ? getWindowSeconds(parent.startTime, endTime) > 0
          : true
      )
      // To the minute, as sent: an end later this minute is past once sent.
      .test('future', t(labelEndInFuture), (endTime) =>
        isValidDate(endTime) ? toSentTime(endTime) > Date.now() : true
      )
      .test('max-year', t(labelEndBefore2100), (endTime) =>
        isValidDate(endTime) ? endTime.getTime() < endTimeLimit : true
      ),
    hostGroups: targetSchema,
    hosts: targetSchema,
    kind: string().oneOf(['fixed', 'flexible']),
    pollers: targetSchema,
    serviceGroups: targetSchema,
    services: targetSchema,
    startTime: dateSchema,
    withServices: object({ checked: bool() })
  }) as unknown as Schema<DowntimeFormValues>;
};

export const useValidationSchema = (): Schema<DowntimeFormValues> => {
  const { t } = useTranslation();

  return getValidationSchema(t);
};
