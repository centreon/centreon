import Actions from './ServiceGroups.Actions';
import Filters from './ServiceGroups.Filters';
import Listing from './ServiceGroups.Listing';

describe('Service groups configuration: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Filters();
  Actions();
});
