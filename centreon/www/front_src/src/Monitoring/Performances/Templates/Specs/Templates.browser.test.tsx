import Actions from './Templates.Actions';
import Form from './Templates.Form';
import Listing from './Templates.Listing';
import Permissions from './Templates.Permissions';

describe('Graph templates: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Form();
  Actions();
  Permissions();
});
