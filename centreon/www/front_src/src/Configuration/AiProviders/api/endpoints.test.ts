import {
  getAiProvidersCountEndpoint,
  getAiProvidersNamedLikeEndpoint
} from './endpoints';

describe('AI providers endpoints', () => {
  it('asks for a one-item page to count the providers', () => {
    expect(getAiProvidersCountEndpoint()).toBe(
      '/administration/ai-providers?page=1&limit=1'
    );
  });

  it('looks the providers up by a part of their name', () => {
    expect(getAiProvidersNamedLikeEndpoint({ name: 'openai' })).toBe(
      '/administration/ai-providers?name[lk]=openai'
    );
  });

  it('encodes the name it looks up', () => {
    expect(getAiProvidersNamedLikeEndpoint({ name: 'a&b=c d/é' })).toBe(
      '/administration/ai-providers?name[lk]=a%26b%3Dc%20d%2F%C3%A9'
    );
  });

  it('sends no name filter when the name is empty', () => {
    expect(getAiProvidersNamedLikeEndpoint({ name: '' })).toBe(
      '/administration/ai-providers'
    );
  });
});
