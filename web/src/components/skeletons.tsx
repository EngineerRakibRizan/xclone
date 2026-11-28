/** Placeholders shown in the page shell while content streams in. */

export function PostSkeletons({ count = 5 }: { count?: number }) {
  return (
    <div aria-busy="true" aria-label="Loading posts">
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="flex gap-3 border-b border-line px-4 py-4">
          <div className="skeleton size-[42px] shrink-0 !rounded-full" />
          <div className="flex-1 space-y-2.5 pt-1">
            <div className="skeleton h-3.5 w-40" />
            <div className="skeleton h-3.5 w-full" />
            <div className="skeleton h-3.5" style={{ width: `${55 + ((i * 17) % 35)}%` }} />
          </div>
        </div>
      ))}
    </div>
  );
}

export function RowSkeletons({ count = 3 }: { count?: number }) {
  return (
    <div aria-busy="true" aria-label="Loading" className="space-y-4 px-4 py-3">
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="flex items-center gap-3">
          <div className="skeleton size-10 shrink-0 !rounded-full" />
          <div className="flex-1 space-y-2">
            <div className="skeleton h-3 w-28" />
            <div className="skeleton h-3 w-20" />
          </div>
        </div>
      ))}
    </div>
  );
}

export function ProfileSkeleton() {
  return (
    <div aria-busy="true" aria-label="Loading profile">
      <div className="skeleton h-40 w-full !rounded-none sm:h-48" />
      <div className="px-4 pb-4">
        <div className="skeleton -mt-12 size-24 !rounded-full border-4 border-bg" />
        <div className="skeleton mt-4 h-5 w-44" />
        <div className="skeleton mt-2 h-3.5 w-28" />
        <div className="skeleton mt-4 h-3.5 w-3/4" />
      </div>
      <PostSkeletons count={3} />
    </div>
  );
}
