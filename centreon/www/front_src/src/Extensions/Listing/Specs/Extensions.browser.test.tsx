import InstallAll from './Extensions.InstallAll';
import UpdateAll from './Extensions.UpdateAll';

describe('Extensions listing: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  UpdateAll();
  InstallAll();
});
