export interface Point {
  x: number;
  y: number;
}

// Leaves and arrives horizontally.
export const getCurve = (from: Point, to: Point): string => {
  const bend = Math.max(40, Math.abs(to.x - from.x) / 2);

  return `M ${from.x} ${from.y} C ${from.x + bend} ${from.y}, ${to.x - bend} ${to.y}, ${to.x} ${to.y}`;
};
