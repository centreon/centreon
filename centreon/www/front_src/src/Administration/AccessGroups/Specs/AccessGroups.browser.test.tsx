import Actions from './AccessGroups.Actions';
import Form from './AccessGroups.Form';
import Listing from './AccessGroups.Listing';

describe('Access rules: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Actions();
  Form();
});
