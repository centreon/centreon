import {
  getDashboardEditionPath,
  peekWidgetToAdd,
  requestWidgetAddition,
  takeWidgetToAdd
} from './widgetFromNavigation';

const widget = {
  data: { metrics: [] },
  moduleName: 'centreon-widget-graph',
  options: { name: 'Ping' }
};
const now = 1_765_000_000_000;

describe('widget handed over to a dashboard', () => {
  beforeEach(() => {
    sessionStorage.clear();
  });

  it('is taken once, by the dashboard it was asked for', () => {
    requestWidgetAddition({ dashboardId: 4, now, widget });

    expect(takeWidgetToAdd(7, now)).toBeNull();
    expect(takeWidgetToAdd(4, now + 1000)).toEqual(widget);
    expect(takeWidgetToAdd(4, now + 1000)).toBeNull();
  });

  it('can be looked at without being taken', () => {
    requestWidgetAddition({ dashboardId: 4, now, widget });

    expect(peekWidgetToAdd(7, now)).toBeNull();
    expect(peekWidgetToAdd(4, now)).toEqual(widget);
    expect(peekWidgetToAdd(4, now + 61_000)).toBeNull();
    expect(takeWidgetToAdd(4, now)).toEqual(widget);
  });

  it('is dropped once too old', () => {
    requestWidgetAddition({ dashboardId: 4, now, widget });

    expect(takeWidgetToAdd(4, now + 61_000)).toBeNull();
    expect(sessionStorage.length).toBe(0);
  });

  it('ignores and drops anything else stored under its key', () => {
    sessionStorage.setItem('centreon-dashboard-widget-to-add', '{not json');
    expect(takeWidgetToAdd(4, now)).toBeNull();

    requestWidgetAddition({
      dashboardId: 4,
      now,
      widget: { ...widget, moduleName: 1 } as unknown as typeof widget
    });
    expect(takeWidgetToAdd(4, now)).toBeNull();
    expect(sessionStorage.length).toBe(0);
  });

  it('opens the dashboard in edit mode', () => {
    expect(getDashboardEditionPath(4)).toBe(
      '/home/dashboards/library/4?edit=true'
    );
  });
});
