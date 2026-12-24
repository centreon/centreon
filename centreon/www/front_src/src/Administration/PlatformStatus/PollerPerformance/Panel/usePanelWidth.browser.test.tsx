import { act, render, screen } from '@testing-library/react';
import type { ReactElement } from 'react';

import { usePanelWidth } from './usePanelWidth';

const Page = ({ dragTo }: { dragTo: number }): ReactElement => {
  const { isBeside, ref, resize, width } = usePanelWidth();

  return (
    <div ref={ref}>
      <button onClick={() => resize(dragTo)} type="button">
        {`${isBeside ? 'beside' : 'over'} ${width}`}
      </button>
    </div>
  );
};

const getPanel = (pageWidth: number, dragTo = 0): HTMLElement => {
  render(
    <div style={{ width: pageWidth }}>
      <Page dragTo={dragTo} />
    </div>
  );

  return screen.getByRole('button');
};

describe('usePanelWidth: ', () => {
  it.each([
    [3000, 'beside 900'],
    [1600, 'beside 720'],
    [1000, 'beside 560'],
    [999, 'over 560'],
    [400, 'over 400']
  ])('fits a page of %i pixels', (pageWidth, expected) => {
    expect(getPanel(pageWidth)).toHaveTextContent(expected);
  });

  it('leaves room to the map when it is dragged', () => {
    const panel = getPanel(1200, 1100);

    act(() => panel.click());

    expect(panel).toHaveTextContent('beside 760');
  });
});
