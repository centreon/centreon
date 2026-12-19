import { getKeepAliveEndpoint, getTopologyPage } from './keepAlive';

const reactRoutes = {
  '/administration/sessions': '504',
  '/home/dashboards': '104',
  '/home/dashboards/library': '10401'
};

describe('getTopologyPage', () => {
  it('gives the page of a React route of the menu', () => {
    expect(
      getTopologyPage({ pathname: '/administration/sessions', reactRoutes })
    ).toBe('504');
  });

  it('gives the page of the longest route prefixing the location', () => {
    expect(
      getTopologyPage({
        pathname: '/home/dashboards/library/12',
        reactRoutes
      })
    ).toBe('10401');
  });

  it('gives no page for a route merely starting like a menu route', () => {
    expect(
      getTopologyPage({ pathname: '/administration/sessions-old', reactRoutes })
    ).toBeUndefined();
  });

  it('gives no page for a legacy page, which records its page itself', () => {
    expect(
      getTopologyPage({ pathname: '/main.php', reactRoutes })
    ).toBeUndefined();
  });

  it('gives no page before the menu is loaded', () => {
    expect(
      getTopologyPage({ pathname: '/administration/sessions' })
    ).toBeUndefined();
  });
});

describe('getKeepAliveEndpoint', () => {
  it('sends the page of a React page', () => {
    expect(getKeepAliveEndpoint('504')).toBe(
      './api/internal.php?object=centreon_keepalive&action=keepAlive&page=504'
    );
  });

  it('sends no page from a legacy page', () => {
    expect(getKeepAliveEndpoint()).toBe(
      './api/internal.php?object=centreon_keepalive&action=keepAlive'
    );
  });
});
