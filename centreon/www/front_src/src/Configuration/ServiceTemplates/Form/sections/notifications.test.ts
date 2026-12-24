import { mergeDeepRight } from 'ramda';

import {
  getDefaultValues,
  getDetailDecoder,
  getPayload
} from '../../../ResourceForm/blocks';
import { getServiceTemplateResponse } from '../../Specs/utils';
import { notificationsBlocks } from './notifications';

const onPrem = { isCloudPlatform: false };

const decode = (detail: unknown): Record<string, unknown> => {
  const decoded = getDetailDecoder<Record<string, unknown>>({
    blocks: notificationsBlocks,
    context: onPrem,
    name: 'Service template'
  }).decode(detail);

  expect(decoded.isOk()).toBe(true);

  return decoded.isOk() ? decoded.value : {};
};

describe('Service template notifications', () => {
  it('never sends "inherit only contacts from host"', () => {
    const payload = getPayload(
      notificationsBlocks,
      decode(getServiceTemplateResponse(1)),
      { ...onPrem, isAdditiveInheritanceEnabled: true }
    );

    expect(payload.notifications).not.toHaveProperty(
      'use_only_contacts_from_host'
    );
    expect(payload.notifications).toMatchObject({
      contact_groups: [3],
      contacts: [1],
      options: ['warning', 'critical', 'recovery'],
      timeperiod_id: 20
    });
  });

  it('reads back every notify-on option the API spells', () => {
    const readBack = (options: Array<string>): unknown =>
      (
        getPayload(
          notificationsBlocks,
          decode(
            mergeDeepRight(getServiceTemplateResponse(1), {
              notifications: { options }
            })
          ),
          onPrem
        ).notifications as { options?: Array<string> }
      ).options;
    const allButNone = [
      'warning',
      'unknown',
      'critical',
      'recovery',
      'flapping',
      'downtime_scheduled'
    ];

    expect(readBack(allButNone)).toEqual(allButNone);
    expect(readBack(['none'])).toEqual(['none']);
  });

  it('opens a template without notifications on the defaults', () => {
    expect(decode(getServiceTemplateResponse(2))).toEqual(
      getDefaultValues(notificationsBlocks, onPrem)
    );
  });

  it('has nothing to send on cloud', () => {
    expect(
      getPayload(
        notificationsBlocks,
        getDefaultValues(notificationsBlocks, onPrem),
        { isCloudPlatform: true }
      )
    ).toEqual({});
  });
});
