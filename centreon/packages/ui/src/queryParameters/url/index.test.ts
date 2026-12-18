import { getUrlQueryParameters } from '.';

const withSearch = (search: string): void => {
  window.history.pushState({}, '', `/page${search}`);
};

describe('getUrlQueryParameters', () => {
  it('reads the values set as JSON', () => {
    withSearch(
      `?filter=${encodeURIComponent(JSON.stringify({ name: 'all' }))}&limit=20&open=true`
    );

    expect(getUrlQueryParameters()).toEqual({
      filter: { name: 'all' },
      limit: 20,
      open: true
    });
  });

  it('keeps as they are the values another page put that are not JSON', () => {
    withSearch(
      '?start=2026-12-10T08:00:00.000Z&host=10.0.0.1&service=Ping&path=/x'
    );

    expect(getUrlQueryParameters()).toEqual({
      host: '10.0.0.1',
      path: '/x',
      service: 'Ping',
      start: '2026-12-10T08:00:00.000Z'
    });
  });
});
