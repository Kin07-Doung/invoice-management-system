/** CKB logo images served from /public/brand (generated from the official logo). */

export function BrandMark({ className = 'h-8 w-auto' }: { className?: string }) {
  return <img src="/brand/ckb-mark.png" alt="CKB" className={className} />
}

export function BrandLogo({ className = 'h-24 w-auto' }: { className?: string }) {
  return <img src="/brand/ckb-logo.png" alt="Camko Brothers Co., Ltd" className={className} />
}

/** Logo mark on a white tile, for use on the dark brand backgrounds. */
export function BrandTile({ size = 'md' }: { size?: 'sm' | 'md' }) {
  const box = size === 'sm' ? 'h-9 w-12 rounded-md p-1' : 'h-11 w-14 rounded-lg p-1.5'
  return (
    <span className={`inline-flex shrink-0 items-center justify-center bg-white shadow-sm ring-1 ring-black/5 ${box}`}>
      <BrandMark className="max-h-full w-auto" />
    </span>
  )
}
