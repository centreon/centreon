import Actions from './ActionAccesses.Actions';
import Form from './ActionAccesses.Form';
import Listing from './ActionAccesses.Listing';

describe('Action access: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Actions();
  Form();
});
