import {
  aiAlertCorrelationEndpoint,
  aiAvailabilityEndpoint,
  aiResourceExplanationEndpoint
} from './endpoints';

describe('AI assistance endpoints', () => {
  it('are relative to the new kernel base, which the calls pass as baseEndpoint', () => {
    const urls = [
      aiAlertCorrelationEndpoint,
      aiAvailabilityEndpoint,
      aiResourceExplanationEndpoint
    ];

    expect(urls.every((url) => url.startsWith('/ai/'))).toBe(true);
  });
});
