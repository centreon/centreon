import {
  canDisplayBoundaries,
  getValueDomain,
  getValueFontSize,
  minHeightForBoundaries,
  minWidthForBoundaries
} from './utils';

describe('getValueDomain', () => {
  it('starts the domain at zero for positive values, with readable bounds', () => {
    expect(getValueDomain([0.4, 1.67, 2.3])).toEqual([0, 2.5]);
  });

  it('ends the domain at zero for negative values', () => {
    expect(getValueDomain([-12, -3])).toEqual([-12, 0]);
  });

  it('spans zero for values on both sides', () => {
    expect(getValueDomain([-4, 7])).toEqual([-4, 8]);
  });

  it('returns a unit domain when there is no value', () => {
    expect(getValueDomain([])).toEqual([0, 1]);
  });

  it('returns a unit domain when every value is zero', () => {
    expect(getValueDomain([0, 0])).toEqual([0, 1]);
  });
});

describe('getValueFontSize', () => {
  it('is bounded by the height of a wide tile', () => {
    expect(getValueFontSize({ height: 100, text: '34%', width: 1000 })).toBe(
      40
    );
  });

  it('shrinks a long value to the width of the tile', () => {
    expect(
      getValueFontSize({ height: 400, text: '340032.4232 B', width: 300 })
    ).toBe(31);
  });

  it('never exceeds the largest size', () => {
    expect(getValueFontSize({ height: 1000, text: '1', width: 1000 })).toBe(80);
  });

  it('never goes below the smallest size', () => {
    expect(getValueFontSize({ height: 10, text: '34%', width: 10 })).toBe(12);
  });
});

describe('canDisplayBoundaries', () => {
  it('displays the boundaries on a large enough tile', () => {
    expect(
      canDisplayBoundaries({
        height: minHeightForBoundaries,
        width: minWidthForBoundaries
      })
    ).toBe(true);
  });

  it('hides the boundaries on a short tile', () => {
    expect(
      canDisplayBoundaries({
        height: minHeightForBoundaries - 1,
        width: 1000
      })
    ).toBe(false);
  });

  it('hides the boundaries on a narrow tile', () => {
    expect(
      canDisplayBoundaries({
        height: 1000,
        width: minWidthForBoundaries - 1
      })
    ).toBe(false);
  });
});
