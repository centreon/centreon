import Actions from './Sessions.Actions';
import Listing from './Sessions.Listing';
import Permissions from './Sessions.Permissions';

describe('Sessions: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Actions();
  Permissions();
});
