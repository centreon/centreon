import Actions from './MenuAccesses.Actions';
import Form from './MenuAccesses.Form';
import Listing from './MenuAccesses.Listing';

describe('Menu access: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Actions();
  Form();
});
