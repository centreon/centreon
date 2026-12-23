import Actions from './ResourceAccesses.Actions';
import Form from './ResourceAccesses.Form';
import Listing from './ResourceAccesses.Listing';

describe('Resource access: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Actions();
  Form();
});
