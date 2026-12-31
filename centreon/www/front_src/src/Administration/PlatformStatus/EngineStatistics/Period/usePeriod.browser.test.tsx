import { act, renderHook, waitFor } from '@testing-library/react';
import { createStore, Provider } from 'jotai';

import { presets } from './presets';
import { usePeriod } from './usePeriod';

const interval = {
  end: new Date('2026-10-05T12:00:00Z'),
  start: new Date('2026-10-05T10:00:00Z')
};
const period = { end: '2026-10-05T12:00:00Z', start: '2026-10-05T10:00:00Z' };

const wait = (milliseconds: number): Promise<void> =>
  act(() => new Promise<void>((resolve) => setTimeout(resolve, milliseconds)));

const renderPeriod = (
  store = createStore()
): ReturnType<typeof renderHook<ReturnType<typeof usePeriod>, unknown>> =>
  renderHook(usePeriod, {
    wrapper: ({ children }) => <Provider store={store}>{children}</Provider>
  });

describe('usePeriod: ', () => {
  it('moves a preset up to now, dates included', async () => {
    const { result } = renderPeriod();
    act(() => result.current.selectPreset(presets[0]));
    const { end } = result.current.dates;
    await wait(1100);

    let hasMoved = false;
    act(() => {
      hasMoved = result.current.moveToNow();
    });

    expect(hasMoved).toBe(true);
    expect(result.current.preset).toBe(presets[0]);
    expect(result.current.dates.end.getTime()).toBeGreaterThan(end.getTime());
    expect(new Date(result.current.period.end).getTime()).toBe(
      Math.floor(result.current.dates.end.getTime() / 1000) * 1000
    );
  });

  it('does not move the dates of a zoom', () => {
    const { result } = renderPeriod();

    act(() => result.current.zoom(interval));

    expect(result.current).toMatchObject({
      dates: interval,
      period,
      preset: null
    });
    expect(result.current.moveToNow()).toBe(false);
    expect(result.current.period).toEqual(period);
  });

  it('loads the dates once they are typed', async () => {
    const { result } = renderPeriod();
    act(() => result.current.zoom(interval));

    const date = new Date('2026-10-04T10:00:00Z');
    act(() => result.current.changeDate({ date, property: 'start' }));

    expect(result.current.dates.start).toBe(date);
    expect(result.current.period).toEqual(period);
    await waitFor(() =>
      expect(result.current.period).toEqual({
        ...period,
        start: '2026-10-04T10:00:00Z'
      })
    );
  });

  it.each([
    [
      'a preset',
      ({ selectPreset }: ReturnType<typeof usePeriod>) =>
        selectPreset(presets[2])
    ],
    [
      'a zoom',
      ({ zoom }: ReturnType<typeof usePeriod>) =>
        zoom({ ...interval, start: new Date('2026-10-05T11:00:00Z') })
    ],
    [
      'a date that is not valid',
      ({ changeDate }: ReturnType<typeof usePeriod>) =>
        changeDate({ date: new Date(Number.NaN), property: 'start' })
    ]
  ])('forgets the date typed just before %s', async (_, change) => {
    const { result } = renderPeriod();
    act(() => result.current.zoom(interval));

    act(() =>
      result.current.changeDate({
        date: new Date('2026-10-04T10:00:00Z'),
        property: 'start'
      })
    );
    act(() => change(result.current));
    const { period: changed } = result.current;
    await wait(700);

    expect(changed.start).not.toBe('2026-10-04T10:00:00Z');
    expect(result.current.period).toEqual(changed);
  });

  it.each([
    ['a year being typed', 'start', new Date('0202-10-05T10:00:00Z')],
    ['no date', 'start', new Date(Number.NaN)],
    ['an end before the start', 'end', new Date('2026-10-04T10:00:00Z')],
    ['more than five years', 'end', new Date('2032-10-05T10:00:00Z')]
  ])('does not load %s', async (_, property, date) => {
    const { result } = renderPeriod();
    act(() => result.current.zoom(interval));

    act(() => result.current.changeDate({ date, property }));
    await wait(700);

    expect(result.current.dates).toEqual({ ...interval, [property]: date });
    expect(result.current.isRefused).toBe(true);
    expect(result.current.period).toEqual(period);
  });

  it('goes on with the period of the last page', () => {
    const store = createStore();
    const first = renderPeriod(store);
    act(() => first.result.current.selectPreset(presets[2]));
    first.unmount();

    const second = renderPeriod(store);
    expect(second.result.current.preset).toBe(presets[2]);
    act(() => second.result.current.zoom(interval));
    second.unmount();

    expect(renderPeriod(store).result.current).toMatchObject({
      dates: interval,
      period,
      preset: null
    });
  });
});
