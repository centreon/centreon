import { getErrorDetails, getHomePageHref } from './utils';

describe('getErrorDetails', () => {
  it('gives the name and the message of an error', () => {
    expect(getErrorDetails(new TypeError('x is undefined'))).toBe(
      'TypeError: x is undefined'
    );
  });

  it('gives the name of an error without message', () => {
    expect(getErrorDetails(new Error(''))).toBe('Error');
  });

  it('never gives the stack', () => {
    const error = new Error('Boom');

    expect(getErrorDetails(error)).not.toContain('at ');
    expect(error.stack).toContain('Boom');
  });

  it('gives the status of a route error response', () => {
    const routeErrorResponse = {
      data: null,
      internal: true,
      status: 404,
      statusText: 'Not Found'
    };

    expect(getErrorDetails(routeErrorResponse)).toBe('404 Not Found');
  });

  it('gives a thrown value that is not an error', () => {
    expect(getErrorDetails('Boom')).toBe('Boom');
  });
});

describe('getHomePageHref', () => {
  afterEach(() => {
    document.head.innerHTML = '';
  });

  it('gives the base of the application', () => {
    document.head.innerHTML = '<base href="/centreon/" />';

    expect(getHomePageHref()).toBe('/centreon/');
  });

  it('gives the root when the page has no base', () => {
    expect(getHomePageHref()).toBe('/');
  });
});
