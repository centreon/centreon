import { getDefaultValues, getPayload } from '../../../ResourceForm/blocks';
import type { FormValues } from '../../../ResourceForm/models';
import { advancedBlocks } from './advanced';

// `checkOptions` is the check command block's value (Service monitoring
// properties), read by the freshness block only.
const getValues = (checkOptions?: unknown): FormValues => {
  const defaultValues = getDefaultValues(advancedBlocks, {
    isCloudPlatform: false
  });

  return {
    ...defaultValues,
    ...(checkOptions !== undefined && { checkOptions }),
    dataProcessing: {
      ...(defaultValues.dataProcessing as object),
      checkFreshness: 'false',
      freshnessThreshold: 30
    }
  };
};

const onPremiseKeys = [
  'acknowledgment_timeout',
  'check_freshness',
  'comment',
  'event_handler_args',
  'event_handler_command_id',
  'event_handler_enabled',
  'flap_detection_enabled',
  'freshness_threshold',
  'high_flap_threshold',
  'low_flap_threshold',
  'obsess_over_service',
  'retain_non_status_information',
  'retain_status_information',
  'stalking_options'
];

const cloudKeys = [
  'check_freshness',
  'event_handler_command_id',
  'event_handler_enabled',
  'freshness_threshold'
];

describe('service template advanced payload', () => {
  it.each([
    ['onPrem', false, onPremiseKeys],
    ['cloud', true, cloudKeys]
  ])(
    'sends the advanced group with its %s keys only',
    (_name, isCloudPlatform, keys) => {
      const payload = getPayload(advancedBlocks, getValues(), {
        isCloudPlatform: isCloudPlatform as boolean
      });

      // Process perf data and parallel check are never sent.
      expect(Object.keys(payload)).toEqual(['advanced']);
      expect(Object.keys(payload.advanced as object).sort()).toEqual(keys);
    }
  );

  it('keeps the freshness settings without a check command', () => {
    const payload = getPayload(advancedBlocks, getValues(), {
      isCloudPlatform: false
    });

    expect(payload.advanced).toMatchObject({
      check_freshness: 'false',
      freshness_threshold: 30
    });
  });

  it.each([false, true])(
    'forces the freshness settings of a Centreon Monitoring Agent command (cloud: %s)',
    (isCloudPlatform) => {
      const payload = getPayload(
        advancedBlocks,
        getValues({
          args: '',
          command: { id: 2, isCentreonMonitoringAgent: true, name: 'cma' }
        }),
        { isCloudPlatform }
      );

      expect(payload.advanced).toMatchObject({
        check_freshness: 'true',
        freshness_threshold: 500
      });
    }
  );
});
