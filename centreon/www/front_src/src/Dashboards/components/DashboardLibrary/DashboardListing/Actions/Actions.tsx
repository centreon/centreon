import useIsViewerUser from '../useIsViewerUser';
import AddDashboard from './AddDashboard';
import Filter from './Filter';
import FavoriteFilter from './favoriteFilter';
import ViewMode from './ViewMode';

// Centered on the whole toolbar, pagination included: positioned against the
// library container. Narrower when the toolbar is, to stay clear of the side
// groups, and back in the flow of the toolbar when it is small.
const searchClassName =
  'absolute left-1/2 w-[min(560px,calc(100%-720px))] min-w-60 -translate-x-1/2 @max-[900px]:static @max-[900px]:ml-4 @max-[900px]:w-auto @max-[900px]:max-w-140 @max-[900px]:flex-1 @max-[900px]:translate-x-0 [&_.MuiInputBase-root]:h-8';

const Actions = ({ openConfig }: { openConfig: () => void }): JSX.Element => {
  const isViewer = useIsViewerUser();

  return (
    <div className="mb-0.75 flex min-h-8 w-full items-center">
      <div className="flex items-center gap-4">
        {!isViewer && <AddDashboard openConfig={openConfig} />}
        <ViewMode />
        <FavoriteFilter />
      </div>
      <div className={searchClassName}>
        <Filter />
      </div>
    </div>
  );
};

export default Actions;
